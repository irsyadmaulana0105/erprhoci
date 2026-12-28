<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasLabel;

enum DayStatus: string implements HasLabel
{
    case Present = 'hadir';
    case Late = 'terlambat';
    case Sick = 'sakit';
    case Permit = 'izin';
    case Annual = 'cuti';
    case Absent = 'alpa';
    case Off = 'libur';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function hasAttendance(): bool
    {
        return $this === self::Present || $this === self::Late;
    }
}
