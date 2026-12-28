<?php

namespace App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;

use App\Concerns\SavesLetterDetails;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Models\Rochi\PurchaseOrder;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    use SavesLetterDetails;

    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function numberField(): string
    {
        return 'number';
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->withLetterDetails($data, $this->getRecord(), 'vendor_id');
    }

    protected function afterSave(): void
    {
        /** @var PurchaseOrder $record */
        $record = $this->getRecord();
        $record->recalculateTotals();
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
