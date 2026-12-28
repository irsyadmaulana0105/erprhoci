<?php

namespace App\Filament\Company\Resources\Rochi\ProjectResource\Pages;

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Models\Rochi\Project;
use App\Services\Rochi\AppAccess;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string | Htmlable
    {
        return $this->getRecord()->name;
    }

    #[On('project-tasks-changed')]
    public function refreshTasks(): void
    {
        $this->getRecord()->unsetRelation('tasks');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\Action::make('createPurchaseOrder')
                ->label('Buat PO')
                ->visible(static fn () => AppAccess::allows(PortalApp::Documents))
                ->color('gray')
                ->url(static fn (Project $record) => PurchaseOrderResource::getUrl('create', ['project' => $record->id])),
            Actions\Action::make('createDeliveryNote')
                ->label('Buat surat jalan')
                ->visible(static fn () => AppAccess::allows(PortalApp::Documents))
                ->color('gray')
                ->url(static fn (Project $record) => DeliveryNoteResource::getUrl('create', ['project' => $record->id])),
        ];
    }
}
