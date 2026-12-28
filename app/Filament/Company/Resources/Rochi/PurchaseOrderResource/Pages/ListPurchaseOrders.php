<?php

namespace App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;

use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat PO'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make()->label('Semua'),
            'draft' => Tab::make()->label('Draf')
                ->modifyQueryUsing(static fn (Builder $query) => $query->where('status', PurchaseOrderStatus::Draft)),
            'sent' => Tab::make()->label('Terkirim')
                ->modifyQueryUsing(static fn (Builder $query) => $query->where('status', '!=', PurchaseOrderStatus::Draft)),
        ];
    }
}
