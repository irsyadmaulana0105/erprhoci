<?php

namespace App\Filament\Company\Resources\Rochi\ProjectResource\Pages;

use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Models\Accounting\Estimate;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected static ?string $title = 'Buat proyek';

    #[Url(as: 'estimate')]
    public ?int $estimateId = null;

    public function mount(): void
    {
        parent::mount();

        if ($estimate = $this->estimate()) {
            $this->data['client_id'] = $estimate->client_id;
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['estimate_id'] = $this->estimate()?->id;

        return $data;
    }

    private function estimate(): ?Estimate
    {
        return $this->estimateId ? Estimate::find($this->estimateId) : null;
    }

    protected function getRedirectUrl(): string
    {
        return ProjectResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
