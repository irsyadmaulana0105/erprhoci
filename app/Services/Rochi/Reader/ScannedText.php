<?php

namespace App\Services\Rochi\Reader;

/**
 * Isi dokumen sebagai baris berisi kata beserta posisinya. Teks tempelan tidak punya posisi, jadi `lines` kosong.
 *
 * @phpstan-type Word array{text: string, x0: float, x1: float, y: float, h: float}
 */
readonly class ScannedText
{
    /**
     * @param  list<list<array{text: string, x0: float, x1: float, y: float, h: float}>>  $lines
     */
    public function __construct(
        public string $text,
        public array $lines = [],
        public bool $usedOcr = false,
    ) {}

    /**
     * @param  list<array{text: string, x0: float, x1: float, y: float, h: float}>  $words
     */
    public static function fromWords(array $words, bool $usedOcr = false): self
    {
        $lines = self::groupIntoLines($words);

        return new self(implode("\n", array_map(self::lineText(...), $lines)), $lines, $usedOcr);
    }

    /**
     * Jarak lebar antar kata ditulis sebagai tab supaya isi dua kolom yang bersebelahan tidak tercampur.
     */
    public static function lineText(array $line): string
    {
        $text = '';

        foreach ($line as $i => $word) {
            if ($i > 0) {
                $text .= 1.5 * $word['h'] < $word['x0'] - $line[$i - 1]['x1'] ? "\t" : ' ';
            }

            $text .= $word['text'];
        }

        return $text;
    }

    private static function groupIntoLines(array $words): array
    {
        usort($words, static fn (array $a, array $b) => $a['y'] <=> $b['y']);

        $lines = [];

        foreach ($words as $word) {
            $last = array_key_last($lines);

            if ($last !== null && abs($word['y'] - $lines[$last][0]['y']) <= 0.35 * min($word['h'], $lines[$last][0]['h'])) {
                $lines[$last][] = $word;
            } else {
                $lines[] = [$word];
            }
        }

        return array_map(static function (array $line): array {
            usort($line, static fn (array $a, array $b) => $a['x0'] <=> $b['x0']);

            return $line;
        }, $lines);
    }
}
