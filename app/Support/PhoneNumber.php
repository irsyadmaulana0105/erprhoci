<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * 0812-3456-7890, +62 812 3456 7890, dan 62812... disimpan sama, yaitu 62812...
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        $digits = preg_replace('/^(620|0|(?=8))/', '62', $digits);

        return preg_match('/^\d{10,15}$/', $digits) ? $digits : null;
    }

    public static function display(?string $phone): ?string
    {
        return $phone === null ? null : preg_replace('/^62/', '0', $phone);
    }
}
