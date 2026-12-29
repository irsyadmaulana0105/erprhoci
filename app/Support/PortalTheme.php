<?php

namespace App\Support;

use App\Models\Company;
use Filament\Support\Colors\Color;

/**
 * Tema navy, teal, amber. Lihat DESIGN.md untuk alasan tiap warna.
 */
class PortalTheme
{
    public static function brandName(): string
    {
        return Company::query()->orderBy('id')->value('name') ?? config('app.name');
    }

    /**
     * Papan logo tanpa slogan. Slogannya hitam, jadi tidak terbaca di menu samping yang gelap.
     */
    public static function brandLogo(): ?string
    {
        return is_file(public_path('images/logo-portal.png')) ? asset('images/logo-portal.png') : null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function colors(): array
    {
        return [
            'primary' => [
                50 => '240, 250, 249',
                100 => '212, 240, 236',
                200 => '170, 224, 218',
                300 => '120, 200, 192',
                400 => '84, 190, 180',
                500 => '23, 149, 138',
                600 => '11, 111, 103',
                700 => '10, 91, 86',
                800 => '11, 73, 71',
                900 => '12, 58, 58',
                950 => '6, 36, 38',
            ],
            // array_replace, bukan spread: spread menomori ulang kunci 50 sampai 950.
            'gray' => array_replace(Color::Slate, [
                500 => '84, 98, 118',
                800 => '30, 53, 83',
                900 => '19, 39, 64',
                950 => '10, 26, 47',
            ]),
            // Shade 600 digelapkan supaya teks dan tombol lolos kontras 4,5:1.
            'danger' => array_replace(Color::Red, [500 => '200, 45, 35', 600 => '180, 35, 24']),
            'success' => array_replace(Color::Green, [600 => '21, 128, 61']),
            'warning' => array_replace(Color::Amber, [600 => '161, 72, 8']),
        ];
    }
}
