<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DeliveryNoteStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Received = 'received';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Sent => 'Dalam pengiriman',
            self::Received => 'Diterima',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Sent => 'primary',
            self::Received => 'success',
        };
    }
}
