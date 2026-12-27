<?php

namespace App\Support;

use App\Models\Company;
use Filament\Support\Colors\Color;

/**
 * Tema Ocean Depths. Lihat DESIGN.md untuk alasan tiap warna.
 */
class PortalTheme
{
    public static function brandName(): string
    {
        return Company::query()->orderBy('id')->value('name') ?? config('app.name');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function colors(): array
    {
        return [
            'primary' => [
                50 => '241, 250, 248',
                100 => '220, 240, 239',
                200 => '188, 227, 228',
                300 => '168, 218, 220',
                400 => '92, 178, 179',
                500 => '45, 139, 139',
                600 => '33, 107, 107',
                700 => '27, 88, 89',
                800 => '24, 70, 73',
                900 => '22, 55, 60',
                950 => '14, 36, 41',
            ],
            // array_replace, bukan spread: spread menomori ulang kunci 50 sampai 950.
            'gray' => array_replace(Color::Slate, [
                500 => '84, 98, 118',
                800 => '36, 48, 67',
                900 => '26, 35, 50',
                950 => '17, 24, 36',
            ]),
            // Shade 600 digelapkan supaya teks dan tombol lolos kontras 4,5:1.
            'danger' => array_replace(Color::Red, [500 => '200, 45, 35', 600 => '180, 35, 24']),
            'success' => array_replace(Color::Green, [600 => '21, 128, 61']),
            'warning' => array_replace(Color::Amber, [600 => '161, 72, 8']),
        ];
    }
}
