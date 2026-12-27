<?php

namespace App\Support;

class Quantity
{
    public static function format(float | string $quantity, ?string $unit = null): string
    {
        $number = rtrim(rtrim(number_format((float) $quantity, 2, ',', '.'), '0'), ',');

        return trim("{$number} {$unit}");
    }
}
