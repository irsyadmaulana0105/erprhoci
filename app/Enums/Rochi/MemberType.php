<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum MemberType: string implements HasDescription, HasLabel
{
    case Employee = 'karyawan';
    case Intern = 'magang';

    public function getLabel(): string
    {
        return match ($this) {
            self::Employee => 'Karyawan RHOCI',
            self::Intern => 'Magang (MagangHub)',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Employee => 'Absen masuk dan pulang.',
            self::Intern => 'Absen masuk dan pulang, ditambah jurnal harian.',
        };
    }
}
