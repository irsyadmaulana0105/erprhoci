<?php

namespace App\Services\Rochi\Reader;

/**
 * Menyusun kembali daftar barang dari tabel dokumen atau dari teks chat.
 *
 * @phpstan-type Item array{code: ?string, description: string, quantity: ?float, unit: ?string, unit_price: ?float, remark: ?string, problem: ?string}
 */
class ItemTable
{
    private const UNITS = 'units?|pcs|pc|pieces?|buah|bh|sets?|paket|pkt|lots?|ls|lumpsum|m2|m3|m|mtr|meter|cm|mm|km|kg|gr|gram|ton|rolls?|box|boks|dus|lembar|lbr|batang|btg|liter|ltr|hari|minggu|bulan|jam|orang|titik|ttk|pack|pak|lonjor|ljr|ea|each|tabung|rim|sak|pasang|psg|galon|kaleng|botol';

    private const HEADER_WORDS = '/^(no|nomor|item|items|kode|part|tipe|type|sku|deskripsi|description|uraian|nama|barang|jasa|produk|material|pekerjaan|spesifikasi|spec|qty|quantity|kuantitas|volume|vol|jumlah|jml|banyaknya|satuan|unit|uom|sat|harga|price|rate|amount|total|subtotal|keterangan|ket|kondisi|remarks?|catatan|dan|rp|idr|&)$/i';

    private const BREAK = '/^\W*(sub\s*-?\s*total|grand\s*total|total|jumlah\s*(harga|total)|ppn|pajak|diskon|discount|dpp|terbilang|catatan|note|syarat|ketentuan|hormat|demikian|diterima|kondisi\s+umum|pemeriksaan)\b/i';

    /** Setelah baris ini tabelnya selesai. Kop yang terulang di halaman berikutnya tidak termasuk, karena tabelnya bisa berlanjut. */
    private const END = '/^\W*(grand\s*total|total\s*(biaya|harga|keseluruhan|penawaran)|terbilang|catatan|notes?|syarat|ketentuan|demikian|hormat|lampiran)\b/iu';

    /**
     * @return array{items: list<Item>, skipped: list<Item>}
     */
    public function read(ScannedText $scan): array
    {
        $tables = $scan->lines ? $this->fromTables($scan->lines) : [];

        return $tables ? $this->withoutSummaries($tables) : ['items' => $this->fromText($scan->text), 'skipped' => []];
    }

    /**
     * Penawaran dengan lampiran RAB menulis barang yang sama dua kali: satu baris ringkasan di depan, lalu rinciannya.
     *
     * @param  list<list<Item>>  $tables
     */
    private function withoutSummaries(array $tables): array
    {
        $sum = static fn (array $items): float => (float) array_sum(array_map(static fn (array $item) => ($item['quantity'] ?? 0) * ($item['unit_price'] ?? 0), $items));

        $longest = 0;

        foreach ($tables as $i => $items) {
            if (count($items) > count($tables[$longest])) {
                $longest = $i;
            }
        }

        $detailSum = $sum($tables[$longest]);
        $kept = [];
        $skipped = [];

        foreach ($tables as $i => $items) {
            $isSummary = $i !== $longest && count($items) < count($tables[$longest]) && (
                preg_match('/terlampir/i', implode(' ', array_column($items, 'description')))
                || ($detailSum > 0 && collect([1, 1.11, 1.12])->contains(static fn (float $factor) => abs($sum($items) - $detailSum * $factor) < 2))
            );

            $isSummary ? array_push($skipped, ...$items) : array_push($kept, ...$items);
        }

        return ['items' => $kept, 'skipped' => $skipped];
    }

    /**
     * @return list<list<Item>>
     */
    private function fromTables(array $lines): array
    {
        $tables = [];
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $header = $this->header($lines, $i);

            if (! $header) {
                continue;
            }

            [$columns, $start] = $header;
            $end = $start;

            while ($end < $count && ! preg_match(self::END, ScannedText::lineText($lines[$end])) && ! $this->header($lines, $end)) {
                $end++;
            }

            if ($items = $this->rows(array_slice($lines, $start, $end - $start), $columns)) {
                $tables[] = $items;
            }

            $i = $end - 1;
        }

        return $tables;
    }

    /**
     * @return array{0: list<array{role: string, x0: float, x1: float}>, 1: int}|null
     */
    private function header(array $lines, int $index): ?array
    {
        if (count($this->headerWords($lines[$index])) < 3) {
            return null;
        }

        $words = [];
        $end = $index;

        // Judul kolom seperti "Harga Satuan" bisa terpotong menjadi dua atau tiga baris.
        while (isset($lines[$end]) && $end < $index + 4) {
            $isHeader = count($this->headerWords($lines[$end])) === count($lines[$end]);
            $isNear = $end === $index || $lines[$end][0]['y'] - $lines[$end - 1][0]['y'] < 1.8 * $lines[$end][0]['h'];

            if ($end > $index && ! ($isHeader && $isNear)) {
                break;
            }

            array_push($words, ...$lines[$end]);
            $end++;
        }

        if ($index > 0 && count($this->headerWords($lines[$index - 1])) === count($lines[$index - 1])
            && $lines[$index][0]['y'] - $lines[$index - 1][0]['y'] < 1.8 * $lines[$index][0]['h']) {
            $words = [...$lines[$index - 1], ...$words];
        }

        $columns = $this->assignRoles($this->mergeHeaderWords($words));
        $roles = array_column($columns, 'role');

        return in_array('quantity', $roles, true) && in_array('description', $roles, true) ? [$columns, $end] : null;
    }

    private function headerWords(array $line): array
    {
        return array_filter($line, static fn (array $word) => preg_match(self::HEADER_WORDS, trim($word['text'], ' .:/()')) || preg_match('/^\W+$/u', $word['text']));
    }

    private function mergeHeaderWords(array $words): array
    {
        usort($words, static fn (array $a, array $b) => $a['x0'] <=> $b['x0']);

        $columns = [];

        foreach ($words as $word) {
            $last = array_key_last($columns);

            if ($last !== null && 0.45 * $word['h'] > $word['x0'] - $columns[$last]['x1']) {
                $columns[$last]['words'][] = $word;
                $columns[$last]['x1'] = max($columns[$last]['x1'], $word['x1']);
            } else {
                $columns[] = ['words' => [$word], 'x0' => $word['x0'], 'x1' => $word['x1']];
            }
        }

        return array_map(static function (array $column): array {
            usort($column['words'], static fn (array $a, array $b) => [$a['y'], $a['x0']] <=> [$b['y'], $b['x0']]);

            return ['label' => mb_strtolower(implode(' ', array_column($column['words'], 'text'))), 'x0' => $column['x0'], 'x1' => $column['x1']];
        }, $columns);
    }

    private function assignRoles(array $columns): array
    {
        $taken = [];

        foreach ($columns as $i => $column) {
            $label = $column['label'];
            $isLast = $i === array_key_last($columns);

            $role = match (true) {
                (bool) preg_match('/^(no\.?|nomor|item)$/', $label) && $i === 0 => 'number',
                (bool) preg_match('/total|jumlah\s*harga|amount/', $label) => 'total',
                (bool) preg_match('/harga|price|rate/', $label) => isset($taken['price']) ? 'total' : 'price',
                (bool) preg_match('/^(qty|quantity|kuantitas|vol|volume|jml|banyaknya)\b/', $label) => 'quantity',
                (bool) preg_match('/^jumlah/', $label) => isset($taken['quantity']) || (isset($taken['price']) && $isLast) ? 'total' : 'quantity',
                (bool) preg_match('/^(satuan|unit|uom|sat)\b/', $label) => 'unit',
                (bool) preg_match('/^(ket|kondisi|remark|catatan)/', $label) => 'remark',
                (bool) preg_match('/kode|part|tipe|type|sku/', $label) && ! isset($taken['description']) => 'code',
                default => isset($taken['description']) ? 'detail' : 'description',
            };

            if (isset($taken[$role]) && ! in_array($role, ['detail', 'remark'], true)) {
                $role = 'remark';
            }

            $taken[$role] = true;
            $columns[$i]['role'] = $role;
        }

        // Tabel tanpa kolom nama terpisah, misalnya hanya "Kode Barang", tetap punya nama barang.
        if (! isset($taken['description'])) {
            foreach ($columns as $i => $column) {
                if ($column['role'] === 'code') {
                    $columns[$i]['role'] = 'description';
                }
            }
        }

        return $columns;
    }

    private function rows(array $lines, array $columns): array
    {
        $boundaries = $this->boundaries($lines, $columns);
        $columns = $this->findMoneyColumns($lines, $columns, $boundaries);
        $rows = array_map(function (array $line) use ($columns, $boundaries): array {
            $cells = [];

            foreach ($line as $word) {
                $role = $columns[$this->columnAt($word, $boundaries)]['role'];
                $cells[$role] = trim(($cells[$role] ?? '') . ' ' . $word['text']);
            }

            return ['cells' => $cells, 'y' => $line[0]['y'], 'h' => $line[0]['h'], 'type' => $this->rowType($cells, ScannedText::lineText($line))];
        }, $lines);

        return array_values(array_filter(array_map($this->toItem(...), $this->groupRows($rows))));
    }

    private function columnAt(array $word, array $boundaries): int
    {
        $column = 0;

        while (isset($boundaries[$column]) && ($word['x0'] + $word['x1']) / 2 > $boundaries[$column]) {
            $column++;
        }

        return $column;
    }

    /**
     * Judul kolom pada hasil scan bisa salah eja. Kolom yang isinya rupiah tetap dibaca sebagai harga.
     */
    private function findMoneyColumns(array $lines, array $columns, array $boundaries): array
    {
        if (array_intersect(['price', 'total'], array_column($columns, 'role'))) {
            return $columns;
        }

        $cells = [];

        foreach ($lines as $line) {
            if (preg_match(self::BREAK, ScannedText::lineText($line))) {
                continue;
            }

            $row = [];

            foreach ($line as $word) {
                $column = $this->columnAt($word, $boundaries);
                $row[$column] = trim(($row[$column] ?? '') . ' ' . $word['text']);
            }

            foreach ($row as $column => $text) {
                $cells[$column][] = $text;
            }
        }

        $roles = ['price', 'total'];

        foreach ($columns as $i => $column) {
            $texts = $cells[$i] ?? [];
            $money = preg_grep('/^rp\.?\s*\d[\d.,]*(,-)?$/i', $texts);

            if ($roles && $column['role'] === 'detail' && count($money) > count($texts) / 2) {
                $columns[$i]['role'] = array_shift($roles);
            }
        }

        return $columns;
    }

    /**
     * Batas kolom diletakkan di celah yang paling jarang dilewati tulisan di antara dua judul kolom.
     */
    private function boundaries(array $lines, array $columns): array
    {
        $words = [];

        foreach ($lines as $line) {
            if (! preg_match(self::BREAK, ScannedText::lineText($line))) {
                array_push($words, ...$line);
            }
        }

        $boundaries = [];

        for ($i = 0; $i < count($columns) - 1; $i++) {
            $from = ($columns[$i]['x0'] + $columns[$i]['x1']) / 2;
            $to = ($columns[$i + 1]['x0'] + $columns[$i + 1]['x1']) / 2;
            $step = max(($to - $from) / 200, 0.01);
            $best = null;
            $run = null;

            for ($x = $from; $x <= $to; $x += $step) {
                $hits = count(array_filter($words, static fn (array $word) => $word['x0'] < $x && $word['x1'] > $x));

                if ($run === null || $run['hits'] !== $hits) {
                    $run = ['hits' => $hits, 'start' => $x];
                }

                $run['end'] = $x;

                if ($best === null || $run['hits'] < $best['hits'] || ($run['hits'] === $best['hits'] && $run['end'] - $run['start'] > $best['end'] - $best['start'])) {
                    $best = $run;
                }
            }

            $boundaries[] = ($best['start'] + $best['end']) / 2;
        }

        return $boundaries;
    }

    private function rowType(array $cells, string $text): string
    {
        $number = trim($cells['number'] ?? '', ' .)');
        $hasNumber = (bool) preg_match('/^\d{1,3}$/', $number);
        $quantity = $this->splitQuantity($cells['quantity'] ?? '')[0];
        $hasMoney = Amount::parse($cells['price'] ?? '') !== null || Amount::parse($cells['total'] ?? '') !== null;

        return match (true) {
            preg_match(self::BREAK, $text) && ! $hasNumber => 'break',
            preg_match('/^([A-Z]|[IVX]+)$/', $number) && $quantity === null => 'break',
            $quantity !== null && ($hasNumber || $hasMoney || filled($cells['unit'] ?? null) || filled($this->splitQuantity($cells['quantity'])[1])) => 'item',
            $hasNumber && filled($cells['description'] ?? null) => 'item',
            default => 'part',
        };
    }

    /**
     * Nama barang yang panjang turun ke beberapa baris. Tiap baris ditempelkan ke barang yang jaraknya paling rapat.
     */
    private function groupRows(array $rows): array
    {
        $owners = [];
        $previous = null;
        $pending = [];

        foreach ($rows as $i => $row) {
            if ($row['type'] === 'part') {
                $pending[] = $i;

                continue;
            }

            $next = $row['type'] === 'item' ? $i : null;
            $this->attach($pending, $previous, $next, $rows, $owners);
            $pending = [];
            $previous = $next;

            if ($next !== null) {
                $owners[$i] = $i;
            }
        }

        $this->attach($pending, $previous, null, $rows, $owners);

        $groups = [];
        ksort($owners);

        foreach ($owners as $i => $owner) {
            foreach ($rows[$i]['cells'] as $role => $text) {
                $current = $groups[$owner][$role] ?? '';
                $groups[$owner][$role] = trim($current . (str_ends_with($current, '-') ? '' : ' ') . $text);
            }
        }

        ksort($groups);

        return array_values($groups);
    }

    private function attach(array $pending, ?int $previous, ?int $next, array $rows, array &$owners): void
    {
        $chain = array_values(array_filter([$previous, ...$pending, $next], static fn (?int $i) => $i !== null));

        if (! $pending || ($previous === null && $next === null)) {
            return;
        }

        $gaps = [];

        for ($i = 0; $i < count($chain) - 1; $i++) {
            $gaps[$i] = $rows[$chain[$i + 1]]['y'] - $rows[$chain[$i]]['y'];
        }

        $split = null;

        if ($previous !== null && $next !== null) {
            $split = max($gaps) > 1.15 * min($gaps) ? array_search(max($gaps), $gaps, true) : count($gaps) - 1;
        }

        foreach ($pending as $row) {
            $position = array_search($row, $chain, true);
            $toPrevious = $previous !== null && ($next === null || $position <= $split);
            $path = $toPrevious ? array_slice($gaps, 0, $position) : array_slice($gaps, $position);

            if (max($path) <= 1.9 * $rows[$row]['h']) {
                $owners[$row] = $toPrevious ? $previous : $next;
            }
        }
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function splitQuantity(string $value): array
    {
        return preg_match('/^([\d.,]+)\s*([\p{L}\d]*)$/u', trim($value), $match) && Amount::parse($match[1]) !== null
            ? [$match[1], $match[2] ?: null]
            : [null, null];
    }

    private function toItem(array $cells): ?array
    {
        [$quantity, $unit] = $this->splitQuantity($cells['quantity'] ?? '');
        $name = $cells['description'] ?? '';
        $detail = $cells['detail'] ?? '';

        if ($name === '' && $detail === '') {
            return null;
        }

        return $this->item(
            description: implode("\n", array_filter([$name, $detail])),
            quantity: $quantity,
            unit: $cells['unit'] ?? $unit,
            price: $cells['price'] ?? null,
            total: $cells['total'] ?? null,
            code: $cells['code'] ?? null,
            remark: $cells['remark'] ?? null,
            expectsPrice: isset($cells['price']) || isset($cells['total']),
        );
    }

    private function item(string $description, ?string $quantity, ?string $unit, ?string $price, ?string $total, ?string $code = null, ?string $remark = null, bool $expectsPrice = false): array
    {
        $unitPrice = Amount::parse($price);
        $sum = Amount::parse($total);
        $amount = Amount::quantity($quantity, $unitPrice, $sum);

        $problem = match (true) {
            $amount === null => 'jumlahnya tidak terbaca',
            $expectsPrice && $unitPrice === null && $sum === null => 'harganya tidak terbaca',
            $unitPrice === null && $sum !== null => 'harga satuannya dihitung dari total dibagi jumlah',
            $unitPrice !== null && $sum !== null && abs($amount * $unitPrice - $sum) >= 1 => 'jumlah dikali harga satuan tidak sama dengan totalnya',
            default => null,
        };

        if ($unitPrice === null && $sum !== null && $amount) {
            $unitPrice = round($sum / $amount, 2);
        }

        return [
            'code' => $code ? mb_substr($code, 0, 60) : null,
            'description' => $description,
            'quantity' => $amount,
            'unit' => $unit ? mb_substr(mb_strtolower(trim($unit, ' []().')), 0, 30) : null,
            'unit_price' => $unitPrice,
            'remark' => $remark ? mb_substr($remark, 0, 255) : null,
            'problem' => $problem,
        ];
    }

    private function fromText(string $text): array
    {
        $items = [];
        $money = '(?:rp\.?\s*)?\d[\d.,]*(?:\s*(?:rb|ribu|jt|juta))?(?:,-)?';
        $units = '(?:' . self::UNITS . ')';

        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim(preg_replace('/\t+/', ' ', $line));
            $isListed = (bool) preg_match('/^(?:\d{1,3}\s*[.)]|[-•*])\s*/u', $line, $bullet);
            $body = trim($isListed ? substr($line, strlen($bullet[0])) : $line);

            if ($body === '' || preg_match(self::BREAK, $body)) {
                continue;
            }

            $tail = '(?:\s*(?:x|@|,|-|=|:|harga)?\s*@?\s*(?<price>' . $money . ')(?:\s*(?:\/|per)\s*' . $units . ')?(?:\s*=?\s*(?<total>' . $money . '))?)?';

            $isMatch = preg_match('/^(?<name>.*\p{L}.*?)[\s,:(=-]+(?<qty>\d[\d.,]*)\s*(?<unit>' . $units . ')\)?' . $tail . '$/iu', $body, $match)
                || preg_match('/^(?<qty>\d[\d.,]*)\s*(?<unit>' . $units . ')\s+(?<name>\p{L}.*?)(?:\s*[@,=-]\s*(?<price>' . $money . ')(?:\s*(?:\/|per)\s*' . $units . ')?)?$/iu', $body, $match);

            // Kalimat biasa seperti "dikirim dalam 7 hari" bukan barang, jadi baris tanpa nomor harus punya harga.
            if ($isMatch && ($isListed || filled($match['price'] ?? null) || preg_match('/^\d/', $body)) && ! preg_match('/^(lead|waktu|masa|garansi|berlaku|dp)\b/i', $match['name'])) {
                $items[] = $this->item(trim($match['name'], ' ,:-'), $match['qty'], $match['unit'], $match['price'] ?? null, $match['total'] ?? null);
            }
        }

        return $items;
    }
}
