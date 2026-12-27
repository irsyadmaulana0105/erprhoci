<?php

namespace App\Services\Rochi;

use App\Enums\Accounting\AdjustmentCategory;
use App\Enums\Accounting\AdjustmentComputation;
use App\Enums\Accounting\AdjustmentStatus;
use App\Enums\Accounting\AdjustmentType;
use App\Models\Accounting\Adjustment;
use App\Utilities\RateCalculator;

/**
 * PPN yang dipasang di setiap baris penawaran. Tarifnya diatur lewat PORTAL_QUOTATION_TAX_RATE.
 */
class QuotationTax
{
    public static function rate(): float
    {
        return (float) config('portal.quotation_tax_rate');
    }

    public static function label(): string
    {
        return 'PPN ' . str_replace('.', ',', (string) self::rate()) . '%';
    }

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        if (self::rate() <= 0) {
            return [];
        }

        $tax = Adjustment::query()
            ->where('category', AdjustmentCategory::Tax)
            ->where('type', AdjustmentType::Sales)
            ->where('status', AdjustmentStatus::Active)
            ->get()
            ->first(static fn (Adjustment $tax) => $tax->computation->isPercentage() && (float) $tax->rate === self::rate());

        $tax ??= Adjustment::create([
            'name' => self::label(),
            'category' => AdjustmentCategory::Tax,
            'type' => AdjustmentType::Sales,
            'computation' => AdjustmentComputation::Percentage,
            'rate' => RateCalculator::decimalToScaledRate(self::rate() / 100),
            'recoverable' => false,
        ]);

        return [$tax->getKey()];
    }
}
