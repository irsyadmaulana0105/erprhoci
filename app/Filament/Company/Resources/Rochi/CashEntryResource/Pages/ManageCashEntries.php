<?php

namespace App\Filament\Company\Resources\Rochi\CashEntryResource\Pages;

use App\Enums\Rochi\CashType;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageCashEntries extends ManageRecords
{
    protected static string $resource = CashEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Catat transaksi'),
        ];
    }

    public function getTabs(): array
    {
        $only = static fn (string $label, CashType ...$types) => Tab::make($label)->modifyQueryUsing(static fn (Builder $query) => $query->whereIn('type', $types));

        return [
            'semua' => Tab::make('Semua'),
            'pemasukan' => $only('Pemasukan', CashType::Income),
            'opex' => $only('Semua opex', ...CashType::opex()),
            'gaji' => $only('Gaji', CashType::Salary),
            'reimburse' => $only('Reimburse', CashType::Reimbursement),
            'capex' => $only('Capex', CashType::Capex),
        ];
    }
}
