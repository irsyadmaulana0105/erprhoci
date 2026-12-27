<?php

namespace App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;

use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryNotes extends ListRecords
{
    protected static string $resource = DeliveryNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat surat jalan'),
        ];
    }
}
