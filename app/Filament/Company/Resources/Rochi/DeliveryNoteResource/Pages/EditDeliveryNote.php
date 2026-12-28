<?php

namespace App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;

use App\Concerns\SavesLetterDetails;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDeliveryNote extends EditRecord
{
    use SavesLetterDetails;

    protected static string $resource = DeliveryNoteResource::class;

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
        return $this->withLetterDetails($data, $this->getRecord(), 'client_id');
    }

    protected function getRedirectUrl(): string
    {
        return DeliveryNoteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
