<?php

namespace App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;

use App\Concerns\FillsFromDocument;
use App\Concerns\SavesLetterDetails;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Models\Common\Offering;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\Reader\ReadResult;
use App\Utilities\Currency\CurrencyAccessor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

class CreatePurchaseOrder extends CreateRecord
{
    use FillsFromDocument;
    use SavesLetterDetails;

    protected static string $resource = PurchaseOrderResource::class;

    protected static ?string $title = 'Buat purchase order';

    #[Url(as: 'project')]
    public ?int $projectId = null;

    public function mount(): void
    {
        parent::mount();

        if ($this->projectId) {
            $this->data['project_id'] = $this->projectId;
        }
    }

    protected function numberField(): string
    {
        return 'number';
    }

    protected function partyField(): string
    {
        return 'vendor_id';
    }

    protected function sourceHint(): string
    {
        return 'Pakai penawaran dari pemasok, supaya barang dan harganya tidak perlu diketik ulang.';
    }

    protected function mapFields(ReadResult $result): array
    {
        $dueDate = $result->value('due_date');

        return [
            'attention' => ['label' => 'PIC pemasok', 'value' => $result->value('contact'), 'sure' => $result->isSure('contact')],
            'quote_reference' => ['label' => 'Nomor penawaran pemasok', 'value' => $result->value('number'), 'sure' => true],
            'expected_date' => ['label' => 'Barang diharapkan tiba', 'value' => $dueDate >= company_today()->toDateString() ? $dueDate : null, 'sure' => true, 'shown' => $dueDate ? Carbon::parse($dueDate)->translatedFormat('j F Y') : null],
            'payment_terms' => ['label' => 'Syarat pembayaran', 'value' => $result->value('payment_terms'), 'sure' => true],
            'tax_rate' => $result->value('tax_included') ? [
                'label' => 'PPN (%)',
                'value' => '0',
                'sure' => false,
                'default' => true,
                'shown' => '0',
            ] : ['label' => 'PPN (%)', 'value' => $result->value('tax_rate'), 'sure' => true, 'default' => (float) ($this->data['tax_rate'] ?? 0) === 0.0, 'blank' => '0'],
            'tax_note' => ['label' => 'Catatan PPN', 'value' => $result->value('tax_note'), 'sure' => false, 'info' => true],
        ];
    }

    protected function mapItem(array $item, ?Offering $offering, ReadResult $result): array
    {
        [$name, $detail] = self::splitItem($item['description']);

        return [
            'offering_id' => $offering?->id,
            'code' => $item['code'],
            'description' => $name,
            'specification' => $detail,
            'quantity' => self::formatQuantity($item['quantity']),
            'unit' => $item['unit'] ?? $offering?->unit,
            'unit_price' => self::formatPrice($item['unit_price']),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['currency_code'] = CurrencyAccessor::getDefaultCurrency();

        return $this->withLetterDetails($data);
    }

    protected function afterCreate(): void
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
