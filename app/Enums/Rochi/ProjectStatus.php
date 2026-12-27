<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ProjectStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Direncanakan',
            self::Active => 'Berjalan',
            self::OnHold => 'Ditunda',
            self::Completed => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Active => 'primary',
            self::OnHold => 'warning',
            self::Completed => 'success',
        };
    }

    /**
     * @return array<self>
     */
    public static function open(): array
    {
        return [self::Planned, self::Active];
    }
}
