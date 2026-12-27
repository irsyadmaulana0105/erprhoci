<?php

namespace App\Filament\Company\Resources\Rochi\ProjectResource\Pages;

use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\ProjectResource\Widgets\ProjectsGantt;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat proyek'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectsGantt::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int | string | array
    {
        return 1;
    }
}
