<?php

namespace App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;

use App\Concerns\FillsFromDocument;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Models\Common\Offering;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\Project;
use App\Services\Rochi\Reader\ReadResult;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

class CreateDeliveryNote extends CreateRecord
{
    use FillsFromDocument;

    protected static string $resource = DeliveryNoteResource::class;

    protected static ?string $title = 'Buat surat jalan';

    #[Url(as: 'project')]
    public ?int $projectId = null;

    public function mount(): void
    {
        parent::mount();

        if ($this->projectId && $project = Project::with('client')->find($this->projectId)) {
            $this->data = [
                ...$this->data,
                'project_id' => $project->id,
                'client_id' => $project->client_id,
                ...DeliveryNote::addressFor($project->client),
            ];
        }
    }

    protected function partyField(): string
    {
        return 'client_id';
    }

    protected function needsPrices(): bool
    {
        return false;
    }

    protected function sourceHint(): string
    {
        return 'Pakai PO dari klien, supaya daftar barangnya sama persis dengan yang dipesan.';
    }

    protected function mapFields(ReadResult $result): array
    {
        $address = $result->value('delivery_address') ?? $result->value('address');

        return [
            'recipient_name' => ['label' => 'Nama penerima', 'value' => $result->value('contact'), 'sure' => false],
            'recipient_phone' => ['label' => 'Telepon penerima', 'value' => $result->value('phone'), 'sure' => false],
            'address' => ['label' => 'Alamat kirim', 'value' => $address, 'sure' => $result->value('delivery_address') !== null],
            'client_po_number' => ['label' => 'Nomor PO klien', 'value' => $result->value('number'), 'sure' => true],
        ];
    }

    protected function mapItem(array $item, ?Offering $offering, ReadResult $result): array
    {
        return [
            'offering_id' => $offering?->id,
            'code' => $item['code'],
            'description' => str_replace("\n", ', ', $item['description']),
            'quantity' => self::formatQuantity($item['quantity']),
            'unit' => $item['unit'] ?? $offering?->unit,
            'condition' => $item['remark'],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return DeliveryNoteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
