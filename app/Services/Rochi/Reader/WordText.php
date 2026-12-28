<?php

namespace App\Services\Rochi\Reader;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

/**
 * Mengambil isi berkas Word (.docx). Kolom tabel diberi posisi seperti di halaman, supaya dibaca dengan cara yang sama seperti PDF.
 */
class WordText
{
    private const MAX_XML = 20_000_000;

    private const WORDPROCESSING = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const HEIGHT = 10.0;

    private const LINE = 14.0;

    private const PAGE_WIDTH = 480.0;

    private DOMXPath $xpath;

    /** @var list<array{text: string, x0: float, x1: float, y: float, h: float}> */
    private array $words = [];

    private float $y = 0;

    /** @var array<string, int> */
    private array $counters = [];

    public static function isWord(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $isWord = $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $isWord;
    }

    public function read(string $path): ScannedText
    {
        $this->words = $this->counters = [];
        $this->y = 0;

        foreach ($this->parts($path) as $xml) {
            $document = new DOMDocument;

            if (! @$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new UnreadableDocument('Berkas Word ini rusak. Buka di Word, simpan ulang, lalu unggah lagi.');
            }

            $this->xpath = new DOMXPath($document);
            $this->xpath->registerNamespace('w', self::WORDPROCESSING);
            $this->xpath->registerNamespace('mc', 'http://schemas.openxmlformats.org/markup-compatibility/2006');

            foreach ($this->nodes('//*[self::w:p or self::w:tbl][not(ancestor::w:tbl)][not(ancestor::mc:Fallback)]') as $node) {
                $node->localName === 'tbl' ? $this->addTable($node) : $this->addParagraph($node);
            }
        }

        if (! $this->words) {
            throw new UnreadableDocument('Tidak ada tulisan di berkas Word ini. Kalau isinya berupa gambar, unggah gambarnya langsung.');
        }

        return ScannedText::fromWords($this->words);
    }

    /**
     * @return list<string>
     */
    private function parts(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnreadableDocument('Berkas Word ini tidak bisa dibuka. Simpan ulang sebagai .docx lalu unggah lagi.');
        }

        try {
            $names = array_filter(array_map(static fn (int $index) => (string) $zip->getNameIndex($index), range(0, $zip->numFiles - 1)), static fn (string $name) => (bool) preg_match('#^word/header\d*\.xml$#', $name));
            sort($names);
            $parts = [];

            foreach ([...$names, 'word/document.xml'] as $name) {
                if (($zip->statName($name)['size'] ?? 0) > self::MAX_XML) {
                    throw new UnreadableDocument('Berkas Word ini terlalu besar. Hapus halaman yang tidak perlu lalu unggah lagi.');
                }

                $parts[] = (string) $zip->getFromName($name);
            }

            // Kop yang sama biasanya disimpan sampai tiga kali: halaman pertama, ganjil, dan genap.
            return array_values(array_unique($parts));
        } finally {
            $zip->close();
        }
    }

    private function addParagraph(DOMElement $paragraph): void
    {
        $prefix = $this->nodes('./w:pPr/w:numPr', $paragraph) ? '- ' : '';

        foreach ($this->lines($paragraph) as $line) {
            if (trim($line) !== '') {
                $this->y += $this->place($prefix . $line, 0, self::PAGE_WIDTH, $this->y);
                $prefix = '';
            }
        }
    }

    private function addTable(DOMElement $table): void
    {
        $widths = array_map(fn (DOMNode $column) => max(1, (float) $column->getAttributeNS(self::WORDPROCESSING, 'w')), $this->nodes('./w:tblGrid/w:gridCol', $table));
        $scale = $widths ? self::PAGE_WIDTH / array_sum($widths) : 1;

        foreach ($this->nodes('.//w:tr[count(ancestor::w:tbl) = ' . (count($this->nodes('./ancestor::w:tbl', $table)) + 1) . ']', $table) as $row) {
            $cells = $this->nodes('.//w:tc[count(ancestor::w:tr) = ' . (count($this->nodes('./ancestor::w:tr', $row)) + 1) . ']', $row);
            $column = 0;
            $height = self::LINE;

            foreach ($cells as $position => $cell) {
                $span = max(1, (int) $this->xpath->evaluate('string(./w:tcPr/w:gridSpan/@w:val)', $cell));
                $left = $widths ? array_sum(array_slice($widths, 0, $column)) * $scale : self::PAGE_WIDTH * $position / count($cells);
                $width = $widths ? array_sum(array_slice($widths, $column, $span)) * $scale : self::PAGE_WIDTH / count($cells);
                $column += $span;
                $used = 0;

                foreach ($this->nodes('.//w:p[not(ancestor::mc:Fallback)]', $cell) as $paragraph) {
                    foreach ($this->lines($paragraph) as $line) {
                        $line = trim($line) === '' ? $this->autoNumber($paragraph) : $line;

                        if ($line !== '') {
                            $used += $this->place($line, $left + 3, max(20, $width - 12), $this->y + $used);
                        }
                    }
                }

                $height = max($height, $used);
            }

            $this->y += $height + 4;
        }
    }

    /**
     * Kolom nomor sering memakai penomoran otomatis Word, yang angkanya tidak tersimpan sebagai teks.
     */
    private function autoNumber(DOMElement $paragraph): string
    {
        $list = (string) $this->xpath->evaluate('string(./w:pPr/w:numPr/w:numId/@w:val)', $paragraph);

        return $list === '' || $list === '0' ? '' : (string) ($this->counters[$list] = ($this->counters[$list] ?? 0) + 1);
    }

    /**
     * @return list<string>
     */
    private function lines(DOMElement $paragraph): array
    {
        $text = '';

        foreach ($this->nodes('.//w:r/*[self::w:t or self::w:tab or self::w:br or self::w:cr or self::w:noBreakHyphen][not(ancestor::mc:Fallback)]', $paragraph) as $node) {
            // Kotak teks di dalam paragraf punya paragrafnya sendiri.
            if (! $this->nodes('./ancestor::w:p[1]', $node)[0]?->isSameNode($paragraph)) {
                continue;
            }

            $text .= match ($node->localName) {
                't' => $node->textContent,
                'tab' => "\t",
                'noBreakHyphen' => '-',
                default => "\n",
            };
        }

        return explode("\n", str_replace("\u{00A0}", ' ', $text));
    }

    /**
     * Menaruh teks mulai dari $left, dan turun baris kalau melewati lebar kolomnya.
     */
    private function place(string $text, float $left, float $width, float $y): float
    {
        $x = $left;
        $top = $y;

        foreach (preg_split('/(\t+| +)/', trim($text), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if (trim($part) === '') {
                $x += str_contains($part, "\t") ? 3 * self::HEIGHT : 0.3 * self::HEIGHT;

                continue;
            }

            $length = 0.5 * self::HEIGHT * mb_strlen($part);

            if ($x > $left && $x + $length > $left + $width) {
                $x = $left;
                $y += self::LINE;
            }

            $this->words[] = ['text' => $part, 'x0' => $x, 'x1' => min($x + $length, $left + max($width, 1)), 'y' => $y, 'h' => self::HEIGHT];
            $x += $length;
        }

        return $y - $top + self::LINE;
    }

    /**
     * @return list<DOMElement>
     */
    private function nodes(string $query, ?DOMNode $context = null): array
    {
        return iterator_to_array($this->xpath->query($query, $context), false);
    }
}
