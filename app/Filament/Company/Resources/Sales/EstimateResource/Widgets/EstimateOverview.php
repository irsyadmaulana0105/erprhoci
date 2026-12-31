<?php

namespace App\Filament\Company\Resources\Sales\EstimateResource\Widgets;

use App\Enums\Accounting\EstimateStatus;
use App\Models\Accounting\Estimate;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Widgets\Widget;

/**
 * Jumlah dan nilai semua penawaran, tidak ikut berubah oleh filter tabel.
 */
class EstimateOverview extends Widget
{
    protected static string $view = 'filament.company.rochi.estimate-summary';

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $estimates = Estimate::query()->get(['id', 'status', 'total', 'currency_code']);

        return [
            'groups' => array_map(static function (array $statuses) use ($estimates) {
                $group = $estimates->whereIn('status', $statuses);

                return ['count' => $group->count(), 'total' => CurrencyConverter::formatCentsToMoney($group->sumMoneyInDefaultCurrency('total'))];
            }, [
                'Belum dikirim' => [EstimateStatus::Draft, EstimateStatus::Unsent],
                'Menunggu jawaban' => [EstimateStatus::Sent, EstimateStatus::Viewed],
                'Disetujui klien' => [EstimateStatus::Accepted, EstimateStatus::Converted],
            ]),
        ];
    }
}
