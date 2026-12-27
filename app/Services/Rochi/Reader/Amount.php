<?php

namespace App\Services\Rochi\Reader;

class Amount
{
    /**
     * Baca angka bergaya Indonesia (1.250.000,50) maupun Inggris (1,250,000.50). Null kalau bukan angka yang jelas.
     */
    public static function parse(?string $value): ?float
    {
        $value = preg_replace('/^(rp|idr)\.?|\s+|,-+$|\.-+$|-+$/i', '', preg_replace('/\s+/', '', (string) $value));

        if (preg_match('/^(\d+(?:[.,]\d+)?)(rb|ribu|jt|juta|m|miliar|milyar)$/i', $value, $match)) {
            $times = match (strtolower($match[2])) {
                'rb', 'ribu' => 1_000,
                'jt', 'juta' => 1_000_000,
                default => 1_000_000_000,
            };

            return round((float) str_replace(',', '.', $match[1]) * $times, 2);
        }

        return match (true) {
            (bool) preg_match('/^\d+$/', $value) => (float) $value,
            (bool) preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $value) => (float) str_replace(['.', ','], ['', '.'], $value),
            (bool) preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $value) => (float) str_replace(',', '', $value),
            (bool) preg_match('/^\d+[.,]\d{1,2}$/', $value) => (float) str_replace(',', '.', $value),
            default => null,
        };
    }

    /**
     * Jumlah barang jarang sampai ribuan, jadi "2.500" dibaca dua setengah kecuali harga totalnya membuktikan sebaliknya.
     */
    public static function quantity(?string $value, ?float $price = null, ?float $total = null): ?float
    {
        $number = self::parse($value);

        if ($number !== null && preg_match('/^\d{1,3}[.,]\d{3}$/', trim((string) $value))) {
            $decimal = (float) str_replace(',', '.', trim($value));

            return $price && $total && abs($number * $price - $total) < 1 ? $number : $decimal;
        }

        return $number;
    }
}
