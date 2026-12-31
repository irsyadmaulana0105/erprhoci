<?php

namespace App\Support;

use App\Models\Company;
use Filament\Support\Colors\Color;

/**
 * Tema biru dan hitam dari company profile RHOCI. Lihat DESIGN.md untuk alasan tiap warna.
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
                50 => '239, 246, 253',
                100 => '219, 234, 249',
                200 => '183, 213, 242',
                300 => '150, 196, 238',
                400 => '125, 183, 238',
                500 => '45, 127, 204',
                600 => '15, 99, 176',
                700 => '12, 82, 146',
                800 => '13, 66, 115',
                900 => '14, 53, 91',
                950 => '9, 32, 56',
            ],
            'gray' => [
                50 => '247, 248, 250',
                100 => '236, 238, 241',
                200 => '223, 227, 232',
                300 => '207, 211, 217',
                400 => '170, 177, 187',
                500 => '96, 103, 114',
                600 => '74, 81, 91',
                700 => '58, 64, 72',
                800 => '43, 48, 55',
                900 => '27, 30, 35',
                950 => '17, 19, 22',
            ],
            // Shade 600 digelapkan supaya teks dan tombol lolos kontras 4,5:1.
            'danger' => array_replace(Color::Red, [500 => '200, 45, 35', 600 => '180, 35, 24']),
            'success' => array_replace(Color::Green, [600 => '21, 128, 61']),
            'warning' => array_replace(Color::Amber, [600 => '161, 72, 8']),
        ];
    }
}
