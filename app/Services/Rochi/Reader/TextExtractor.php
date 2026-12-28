<?php

namespace App\Services\Rochi\Reader;

use Illuminate\Support\Facades\Process;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Font;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\XObject\Image;
use Throwable;

/**
 * Mengambil teks dari PDF, Word, foto, atau catatan. Semuanya diproses di server ini, tidak ada berkas yang dikirim keluar.
 */
class TextExtractor
{
    public const MAX_PAGES = 10;

    private const PAGE_GAP = 100_000;

    public function fromFile(string $path): ScannedText
    {
        $mime = mime_content_type($path) ?: '';

        if (str_starts_with($mime, 'image/')) {
            return ScannedText::fromWords($this->ocr($path), true);
        }

        if ($mime === 'application/pdf') {
            return $this->fromPdf($path);
        }

        if (WordText::isWord($path)) {
            return (new WordText)->read($path);
        }

        if (str_starts_with($mime, 'text/')) {
            return $this->fromNote($path);
        }

        throw new UnreadableDocument(file_get_contents($path, length: 4) === "\xD0\xCF\x11\xE0"
            ? 'Ini berkas Word versi lama (.doc). Buka di Word, pilih Simpan Sebagai .docx, lalu unggah lagi.'
            : 'Jenis berkas ini belum bisa dibaca. Unggah PDF, Word (.docx), catatan (.txt), JPG, PNG, atau WebP.');
    }

    private function fromNote(string $path): ScannedText
    {
        $text = (string) file_get_contents($path, length: 200_000);

        $text = match (true) {
            str_starts_with($text, "\xFF\xFE") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($text, "\xFE\xFF") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($text, 'UTF-8') => $text,
            default => mb_convert_encoding($text, 'UTF-8', 'Windows-1252'),
        };
        $text = trim(mb_substr(str_replace(["\u{FEFF}", "\r\n", "\r"], ['', "\n", "\n"], $text), 0, 20_000));

        return $text === '' ? throw new UnreadableDocument('Catatan ini kosong.') : new ScannedText($text);
    }

    private function fromPdf(string $path): ScannedText
    {
        $config = new Config;
        $config->setRetainImageContent(true);
        $config->setDataTmFontInfoHasToBeIncluded(true);

        try {
            $pages = array_slice((new Parser([], $config))->parseFile($path)->getPages(), 0, self::MAX_PAGES);
        } catch (Throwable) {
            throw new UnreadableDocument('PDF ini tidak bisa dibuka. Kalau PDF-nya memakai kata sandi, simpan ulang tanpa kata sandi lalu unggah lagi.');
        }

        $words = [];
        $usedOcr = false;

        foreach ($pages as $number => $page) {
            $pageWords = $this->pageWords($page);

            if ($this->countLetters($pageWords) < 20 && $scan = $this->scannedImage($page)) {
                $pageWords = $this->ocrContent($scan);
                $usedOcr = true;
            }

            $top = $pageWords ? min(array_column($pageWords, 'y')) : 0;

            foreach ($pageWords as $word) {
                $word['y'] += $number * self::PAGE_GAP - $top;
                $words[] = $word;
            }
        }

        if (! $words) {
            throw new UnreadableDocument('Tidak ada tulisan yang terbaca di PDF ini. Coba unggah fotonya (JPG atau PNG), atau tempel teksnya.');
        }

        return ScannedText::fromWords($words, $usedOcr);
    }

    private function countLetters(array $words): int
    {
        return mb_strlen(implode('', array_column($words, 'text')));
    }

    /**
     * Satu potongan teks PDF bisa berisi satu kalimat atau satu huruf, jadi kata disusun ulang dari jarak antar huruf.
     */
    private function pageWords(Page $page): array
    {
        try {
            $fonts = $page->getFonts();
            $chunks = $page->getDataTm();
        } catch (Throwable) {
            return [];
        }

        $words = [];
        $word = null;

        $flush = static function () use (&$words, &$word): void {
            if ($word !== null) {
                $words[] = $word;
                $word = null;
            }
        };

        $chunks = array_values($chunks);

        foreach ($chunks as $index => [$matrix, $text, $fontId, $size]) {
            $height = abs((float) $size * (hypot((float) $matrix[2], (float) $matrix[3]) ?: 1.0));

            if ($height <= 0 || $text === '') {
                continue;
            }

            $x = (float) $matrix[4];
            $y = -(float) $matrix[5];
            $characters = mb_str_split(str_replace("\u{00A0}", ' ', $text));
            $widths = array_map(self::characterWidth(...), $characters);
            $total = array_sum($widths) ?: 1.0;
            $scale = ($this->chunkWidth($fonts[$fontId] ?? null, $text) ?? $total) / $total * $height;

            // Lebar huruf kadang hanya perkiraan. Potongan berikutnya di baris yang sama menunjukkan batas sebenarnya, supaya "11%" tidak menjadi "1% 1".
            $next = $chunks[$index + 1][0] ?? null;

            if ($next && abs(-(float) $next[5] - $y) < 0.35 * $height && (float) $next[4] > $x) {
                $scale = min($scale, ((float) $next[4] - $x) / $total);
            }

            if ($word !== null && (abs($word['y'] - $y) > 0.35 * $height || $x < $word['x0'] || $x - $word['x1'] > 0.2 * $height)) {
                $flush();
            }

            foreach ($characters as $i => $character) {
                $width = $widths[$i] * $scale;

                if (trim($character) === '') {
                    $flush();
                } elseif ($word === null) {
                    $word = ['text' => $character, 'x0' => $x, 'x1' => $x + $width, 'y' => $y, 'h' => $height];
                } else {
                    $word['text'] .= $character;
                    $word['x1'] = $x + $width;
                }

                $x += $width;
            }
        }

        $flush();

        return $words;
    }

    private function chunkWidth(?Font $font, string $text): ?float
    {
        if (! $font) {
            return null;
        }

        try {
            $missing = [];
            $width = @$font->calculateTextWidth($text, $missing);
        } catch (Throwable) {
            return null;
        }

        return $width && ! $missing ? $width / 1000 : null;
    }

    /**
     * Perkiraan lebar huruf terhadap tinggi font, dipakai saat PDF tidak menyertakan ukurannya.
     */
    private static function characterWidth(string $character): float
    {
        return match (true) {
            str_contains(" .,:;'|!iljItf()[]/-", $character) => 0.28,
            str_contains('mwMW@%', $character) => 0.86,
            mb_strtoupper($character) !== mb_strtolower($character) && mb_strtoupper($character) === $character => 0.68,
            default => 0.54,
        };
    }

    private function scannedImage(Page $page): ?string
    {
        $largest = null;
        $area = 0;

        foreach ($page->getXObjects() as $object) {
            if (! $object instanceof Image) {
                continue;
            }

            $details = $object->getDetails();
            $size = (int) ($details['Width'] ?? 0) * (int) ($details['Height'] ?? 0);

            if ($size > $area) {
                [$largest, $area] = [$object->getContent(), $size];
            }
        }

        if ($largest === null || $area < 250_000) {
            return null;
        }

        if (! @getimagesizefromstring($largest)) {
            throw new UnreadableDocument('Hasil scan di PDF ini memakai format gambar yang belum bisa dibaca. Unggah fotonya (JPG atau PNG), atau tempel teksnya.');
        }

        return $largest;
    }

    private function ocrContent(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $content);

        try {
            return $this->ocr($path);
        } finally {
            @unlink($path);
        }
    }

    private function ocr(string $path): array
    {
        $binary = self::tesseract();

        if (! $binary) {
            throw new UnreadableDocument('Dokumen ini berupa foto atau hasil scan, dan pembaca gambar (Tesseract) belum terpasang di server. Tempel teksnya dulu, atau minta admin server memasang Tesseract.');
        }

        try {
            $result = Process::timeout(90)->run([$binary, $path, 'stdout', '-l', $this->languages($binary), '--psm', '4', 'tsv']);
        } catch (Throwable) {
            $result = null;
        }

        if (! $result?->successful()) {
            throw new UnreadableDocument('Gambar ini gagal dibaca. Coba foto ulang dengan cahaya terang dan posisi lurus.');
        }

        $words = [];

        foreach (array_slice(explode("\n", $result->output()), 1) as $row) {
            $column = explode("\t", rtrim($row, "\r"));

            // Garis tabel sering terbaca sebagai tanda baca, jadi hanya kata yang memuat huruf atau angka yang diambil.
            if (count($column) < 12 || (float) $column[10] < 20 || ! preg_match('/[\p{L}\p{N}:&]/u', $column[11])) {
                continue;
            }

            [$left, $top, $width, $height] = array_map(floatval(...), array_slice($column, 6, 4));

            // Garis tabel yang menempel di antara dua kata ikut memisahkan kolomnya.
            $offset = 0;
            $length = max(1, mb_strlen($column[11]));

            foreach (explode('|', $column[11]) as $part) {
                $words[] = [
                    'text' => preg_replace('/^[\s\[\]{}_\\\\‘’“”]+|[\s\[\]{}_\\\\‘’“”]+$/u', '', $part),
                    'x0' => $left + $width * $offset / $length,
                    'x1' => $left + $width * ($offset + mb_strlen($part)) / $length,
                    'y' => $top + $height / 2,
                    'h' => $height,
                ];
                $offset += mb_strlen($part) + 1;
            }
        }

        $words = array_values(array_filter($words, static fn (array $word) => $word['text'] !== ''));

        if (! $words) {
            throw new UnreadableDocument('Tidak ada tulisan yang terbaca di gambar ini. Coba foto ulang dengan cahaya terang dan posisi lurus.');
        }

        // Kotak kata mengikuti bentuk hurufnya. Tinggi seragam membuat pengelompokan baris stabil.
        $heights = array_column($words, 'h');
        sort($heights);
        $height = $heights[intdiv(count($heights), 2)] * 1.25;

        return array_map(static fn (array $word) => [...$word, 'h' => $height], $words);
    }

    private function languages(string $binary): string
    {
        static $languages = [];

        return $languages[$binary] ??= str_contains(Process::run([$binary, '--list-langs'])->output(), "\nind") ? 'ind+eng' : 'eng';
    }

    public static function tesseract(): ?string
    {
        if ($configured = config('portal.reader.tesseract')) {
            return is_file($configured) ? $configured : null;
        }

        foreach (['C:\Program Files\Tesseract-OCR\tesseract.exe', '/usr/bin/tesseract', '/usr/local/bin/tesseract'] as $path) {
            if (@is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
