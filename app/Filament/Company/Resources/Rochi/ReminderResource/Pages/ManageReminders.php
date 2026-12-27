<?php

namespace App\Filament\Company\Resources\Rochi\ReminderResource\Pages;

use App\Filament\Company\Resources\Rochi\ReminderResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageReminders extends ManageRecords
{
    protected static string $resource = ReminderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah pengingat'),
        ];
    }
}
