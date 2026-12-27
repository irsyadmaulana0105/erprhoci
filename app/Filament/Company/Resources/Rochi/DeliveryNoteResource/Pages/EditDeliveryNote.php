<?php

namespace App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;

use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDeliveryNote extends EditRecord
{
    protected static string $resource = DeliveryNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return DeliveryNoteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
