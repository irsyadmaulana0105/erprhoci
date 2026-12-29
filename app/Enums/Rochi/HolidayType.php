<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasLabel;

enum HolidayType: string implements HasLabel
{
    case National = 'nasional';
    case Joint = 'cuti-bersama';
    case Company = 'perusahaan';

    public function getLabel(): string
    {
        return match ($this) {
            self::National => 'Libur nasional',
            self::Joint => 'Cuti bersama',
            self::Company => 'Libur perusahaan',
        };
    }
}
