<?php

namespace App\Filament\Company\Resources\Sales\EstimateResource\Pages;

use App\Concerns\FillsFromDocument;
use App\Concerns\HandlePageRedirect;
use App\Concerns\ManagesLineItems;
use App\Enums\Accounting\AdjustmentCategory;
use App\Enums\Accounting\AdjustmentComputation;
use App\Enums\Accounting\AdjustmentStatus;
use App\Enums\Accounting\AdjustmentType;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Accounting\Adjustment;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Services\Rochi\Reader\ReadResult;
use App\Utilities\Currency\CurrencyAccessor;
use App\Utilities\Currency\CurrencyConverter;
use App\Utilities\RateCalculator;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

class CreateEstimate extends CreateRecord
{
    use FillsFromDocument;
    use HandlePageRedirect;
    use ManagesLineItems;

    protected static string $resource = EstimateResource::class;

    #[Url(as: 'client')]
    public ?int $clientId = null;

    public function mount(): void
    {
        parent::mount();

        if ($this->clientId) {
            $this->data['client_id'] = $this->clientId;

            if ($currencyCode = Client::find($this->clientId)?->currency_code) {
                $this->data['currency_code'] = $currencyCode;
            }
        }
    }

    public function getMaxContentWidth(): MaxWidth | string | null
    {
        return MaxWidth::Full;
    }

    protected function partyField(): string
    {
        return 'client_id';
    }

    protected function itemsField(): string
    {
        return 'lineItems';
    }

    protected function sourceHint(): string
    {
        return 'Pakai permintaan penawaran, PO klien, atau surat penawaran lama.';
    }

    protected function mapFields(ReadResult $result): array
    {
        $taxRate = $result->value('tax_rate');
        $this->missingTaxRate = $taxRate !== null && ! $result->value('tax_included') && ! $this->salesTaxId($taxRate) ? $taxRate : null;
        $contact = implode(', ', array_filter([$result->value('contact'), $result->value('position')]));
        $subject = $result->value('subject');
        $documentDate = $result->value('date');
        $days = preg_match('/(\d{1,3})\s*(?:\([^)]*\)\s*)?hari/i', (string) $result->value('validity'), $match) ? (int) $match[1] : null;
        $expirationDate = $days ? company_today()->parse($this->data['date'] ?? 'today')->addDays($days)->toDateString() : null;

        if ($expirationDate) {
            $this->data['payment_terms'] = 'custom';
        }

        return [
            'attention' => ['label' => 'Ditujukan kepada', 'value' => mb_substr($contact, 0, 120), 'sure' => $result->isSure('contact')],
            'reference_number' => ['label' => 'Nomor referensi', 'value' => $result->value('number'), 'sure' => true],
            // Surat dari klien juga punya perihal, tetapi isinya permintaan mereka, bukan judul penawaran kita.
            ...($subject && preg_match('/penawaran|quotation/i', $subject) && ! preg_match('/permintaan|request/i', $subject)
                ? ['subject' => ['label' => 'Perihal', 'value' => mb_substr($subject, 0, 255), 'sure' => true, 'default' => true]]
                : []),
            'document_date' => ['label' => 'Tanggal di dokumen', 'value' => $documentDate ? Carbon::parse($documentDate)->translatedFormat('j F Y') . '. Penawaran ini memakai tanggal ' . Carbon::parse($this->data['date'] ?? 'today')->translatedFormat('j F Y') : null, 'sure' => false, 'info' => true],
            'expiration_date' => ['label' => 'Berlaku sampai', 'value' => $expirationDate, 'sure' => false, 'default' => true, 'keep' => true, 'shown' => $expirationDate ? Carbon::parse($expirationDate)->translatedFormat('j F Y') . ", {$days} hari dari tanggal penawaran ini" : null],
            'lead_time' => ['label' => 'Waktu pengerjaan', 'value' => $result->value('lead_time'), 'sure' => true],
            'payment_scheme' => ['label' => 'Skema pembayaran', 'value' => $result->value('payment_terms'), 'sure' => true],
            'delivery_terms' => ['label' => 'Kondisi pengiriman dan pajak', 'value' => $result->value('delivery_terms'), 'sure' => true],
            'warranty' => ['label' => 'Garansi', 'value' => $result->value('warranty'), 'sure' => true],
            'tax_note' => ['label' => 'PPN', 'value' => $result->value('tax_note'), 'sure' => false, 'info' => true],
            'missing_tax' => ['label' => "PPN {$taxRate}%", 'value' => $this->missingTaxRate ? 'Belum ada di Pengaturan, jadi belum dihitung di total. Tekan tombol di bawah untuk menambahkannya' : null, 'sure' => false, 'info' => true],
        ];
    }

    protected function mapItem(array $item, ?Offering $offering, ReadResult $result): array
    {
        $taxId = $result->value('tax_rate') && ! $result->value('tax_included') ? $this->salesTaxId($result->value('tax_rate')) : null;

        return [
            'offering_id' => $offering?->id,
            'description' => $item['description'],
            'quantity' => self::formatQuantity($item['quantity']),
            'unit' => $item['unit'] ?? $offering?->unit,
            'unit_price' => $item['unit_price'] === null && $offering
                ? CurrencyConverter::convertCentsToFormatSimple($offering->price, CurrencyAccessor::getFormCurrency())
                : self::formatPrice($item['unit_price']),
            'salesTaxes' => $taxId ? [$taxId] : [],
            'salesDiscounts' => [],
        ];
    }

    public function addTaxFromDocument(): void
    {
        if (! $this->missingTaxRate) {
            return;
        }

        abort_unless(auth()->user()->can('create', Adjustment::class), 403);

        $rate = $this->missingTaxRate;
        $taxId = $this->salesTaxId($rate) ?? Adjustment::create([
            'name' => "PPN {$rate}%",
            'category' => AdjustmentCategory::Tax,
            'type' => AdjustmentType::Sales,
            'computation' => AdjustmentComputation::Percentage,
            'rate' => RateCalculator::decimalToScaledRate((float) $rate / 100),
            'recoverable' => false,
        ])->getKey();

        foreach (array_keys($this->data['lineItems'] ?? []) as $key) {
            $this->data['lineItems'][$key]['salesTaxes'] = [$taxId];
        }

        $this->readSummary['check'] = array_values(array_filter($this->readSummary['check'], static fn (array $row) => $row['label'] !== "PPN {$rate}%"));
        $this->readSummary['read'][] = ['label' => 'Pajak', 'value' => "PPN {$rate}% dipasang di semua barang"];
        $this->missingTaxRate = null;

        Notification::make()->title("PPN {$rate}% ditambahkan dan dihitung")->success()->send();
    }

    private function salesTaxId(string $rate): ?int
    {
        return Adjustment::query()
            ->where('category', AdjustmentCategory::Tax)
            ->where('type', AdjustmentType::Sales)
            ->where('status', AdjustmentStatus::Active)
            ->get()
            ->first(static fn (Adjustment $tax) => $tax->computation->isPercentage() && (float) $tax->rate === (float) $rate)
            ?->id;
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var Estimate $record */
        $record = parent::handleRecordCreation($data);

        $this->handleLineItems($record, collect($data['lineItems'] ?? []));

        $totals = $this->updateDocumentTotals($record, $data);

        $record->updateQuietly($totals);

        return $record;
    }
}
