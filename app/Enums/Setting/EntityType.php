<?php

namespace App\Enums\Setting;

use Filament\Support\Contracts\HasLabel;

enum EntityType: string implements HasLabel
{
    case SoleProprietorship = 'sole_proprietorship';
    case GeneralPartnership = 'general_partnership';
    case LimitedPartnership = 'limited_partnership';
    case LimitedLiabilityPartnership = 'limited_liability_partnership';
    case LimitedLiabilityCompany = 'limited_liability_company';
    case Corporation = 'corporation';
    case Nonprofit = 'nonprofit';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::SoleProprietorship => 'Usaha perorangan',
            self::GeneralPartnership => 'Firma',
            self::LimitedPartnership => 'Persekutuan komanditer (CV)',
            self::LimitedLiabilityPartnership => 'Persekutuan dengan tanggung jawab terbatas (LLP)',
            self::LimitedLiabilityCompany => 'Perseroan terbatas (PT)',
            self::Corporation => 'Perseroan terbuka (Tbk)',
            self::Nonprofit => 'Yayasan atau nirlaba',
        };
    }
}
