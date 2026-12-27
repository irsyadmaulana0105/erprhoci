<?php

namespace App\Enums\Accounting;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EstimateStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Viewed = 'viewed';
    case Unsent = 'unsent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Converted = 'converted';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Sent => 'Terkirim',
            self::Viewed => 'Sudah dilihat',
            self::Unsent => 'Belum dikirim',
            self::Accepted => 'Disetujui klien',
            self::Declined => 'Ditolak klien',
            self::Expired => 'Kedaluwarsa',
            self::Converted => 'Sudah jadi invoice',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Draft, self::Unsent => 'gray',
            self::Sent, self::Viewed => 'primary',
            self::Accepted, self::Converted => 'success',
            self::Declined => 'danger',
            self::Expired => 'warning',
        };
    }
}
