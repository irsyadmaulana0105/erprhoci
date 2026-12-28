<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasLabel;

enum LeaveType: string implements HasLabel
{
    case Sick = 'sakit';
    case Permit = 'izin';
    case Annual = 'cuti';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
