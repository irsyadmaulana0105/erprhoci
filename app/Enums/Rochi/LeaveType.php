<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasLabel;

enum LeaveType: string implements HasLabel
{
    case Sick = 'sakit';
    case Permit = 'izin';
    case Annual = 'cuti';
    case FieldTrip = 'dinas';

    public function getLabel(): string
    {
        return $this === self::FieldTrip ? 'Dinas luar' : ucfirst($this->value);
    }
}
