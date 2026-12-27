<?php

namespace App\Services\Rochi;

use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Accounting\DocumentLineItem;
use App\Models\Accounting\Estimate;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\DeliveryNoteItem;
use App\Models\Rochi\PurchaseOrder;
use App\Models\Rochi\PurchaseOrderItem;
use App\Support\Quantity;
use App\Utilities\Currency\CurrencyConverter;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Data satu surat beserta daftar yang harus dicocokkan orang sebelum surat dicetak.
 */
class Letter
{
    /** @var array<string, array{label: string, value: ?string, required: bool}> */
    private array $fields = [];

    /** @var list<array<string, ?string>> */
    public array $items = [];

    /** @var list<array{label: string, value: string, strong: bool}> */
    public array $totals = [];

    public readonly Company $company;

    private function __construct(public readonly Estimate | PurchaseOrder | DeliveryNote $record, public readonly string $type)
    {
        $this->company = $record->company;
    }

    public static function quotation(Estimate $estimate): self
    {
        $estimate->loadMissing(['client.billingAddress', 'client.primaryContact', 'lineItems.offering', 'lineItems.adjustments', 'company.profile.address']);
        $letter = new self($estimate, 'penawaran');
        $client = $estimate->client;
        $days = $estimate->date && $estimate->expiration_date ? (int) $estimate->date->diffInDays($estimate->expiration_date) : null;

        $letter->add('number', 'Nomor surat', $estimate->estimate_number);
        $letter->add('date', 'Tanggal', self::date($estimate->date));
        $letter->add('subject', 'Perihal', $estimate->subject);
        $letter->add('attention', 'Ditujukan kepada', $estimate->attention ?? $client?->primaryContact?->full_name, false);
        $letter->add('party', 'Klien', $client?->name);
        $letter->add('address', 'Alamat klien', self::address($client?->billingAddress), false);
        $letter->add('reference', 'Nomor referensi', $estimate->reference_number, false);

        foreach ($estimate->lineItems->sortBy('line_number')->values() as $line) {
            /** @var DocumentLineItem $line */
            [$firstLine, $specification] = [Str::before((string) $line->description, "\n"), trim(Str::after((string) $line->description, "\n"))];
            $name = $line->offering?->name;
            $hasSpecification = str_contains((string) $line->description, "\n");
            $letter->addItem([
                'name' => $name ?? $firstLine,
                'detail' => match (true) {
                    $hasSpecification && ($name === null || $firstLine === $name) => $specification,
                    $name && $line->description !== $name => $line->description,
                    default => null,
                },
                'quantity' => Quantity::format($line->quantity),
                'unit' => $line->unit ?? $line->offering?->unit,
                'price' => self::money($line->getRawOriginal('unit_price'), $estimate->currency_code),
                'total' => self::money($line->getRawOriginal('subtotal'), $estimate->currency_code),
            ]);
        }

        $rates = $estimate->lineItems->flatMap->adjustments
            ->filter(static fn ($adjustment) => $adjustment->category->isTax() && $adjustment->computation->isPercentage())
            ->pluck('rate')->unique();

        $letter->addTotals($estimate->currency_code, $estimate->subtotal, $estimate->discount_total, $estimate->tax_total, $rates->count() === 1 ? $rates->first() : null, $estimate->total, 'Total biaya (belum termasuk PPN)');

        $letter->add('validity', 'Masa berlaku', $days ? "Penawaran harga ini berlaku selama {$days} hari kalender sejak tanggal surat diterbitkan." : null, false);
        $letter->add('lead_time', 'Waktu pengerjaan', $estimate->lead_time, false);
        $letter->add('payment_scheme', 'Skema pembayaran', $estimate->payment_scheme, false);
        $letter->add('delivery_terms', 'Kondisi pengiriman dan pajak', $estimate->delivery_terms, false);
        $letter->add('warranty', 'Garansi', $estimate->warranty, false);
        $letter->add('terms', 'Syarat tambahan', $estimate->terms, false);
        $letter->addSignatory('quotation', 'Penanda tangan');

        return $letter;
    }

    public static function purchaseOrder(PurchaseOrder $order): self
    {
        $order->loadMissing(['items', 'vendor.address', 'vendor.contact', 'project', 'company.profile.address']);
        $letter = new self($order, 'po');
        $vendor = $order->vendor;

        $letter->add('number', 'Nomor PO', $order->number);
        $letter->add('date', 'Tanggal PO', self::date($order->date));
        $letter->add('party', 'Pemasok', $vendor?->name);
        $letter->add('address', 'Alamat pemasok', self::address($vendor?->address), false);
        $letter->add('attention', 'PIC pemasok', $order->attention ?? $vendor?->contact?->full_name, false);
        $letter->add('phone', 'Telepon pemasok', $vendor?->contact?->first_available_phone, false);
        $letter->add('email', 'Email pemasok', $vendor?->contact?->email, false);
        $letter->add('quote_reference', 'Ref. penawaran', $order->quote_reference, false);
        $letter->add('project', 'Proyek', $order->project?->name, false);
        $letter->add('expected_date', 'Batas pengiriman', self::date($order->expected_date), false);
        $letter->add('payment_terms', 'Syarat pembayaran', $order->payment_terms, false);
        $letter->add('delivery_address', 'Alamat pengiriman', $order->delivery_address, false);

        foreach ($order->items as $item) {
            /** @var PurchaseOrderItem $item */
            $letter->addItem([
                'code' => $item->code,
                'name' => $item->description,
                'quantity' => Quantity::format($item->quantity),
                'unit' => $item->unit,
                'price' => self::money($item->unit_price, $order->currency_code),
                'total' => self::money($item->amount(), $order->currency_code),
            ]);
        }

        $letter->addTotals($order->currency_code, $order->subtotal, 0, $order->tax_total, (string) (float) $order->tax_rate, $order->total);
        $letter->add('notes', 'Catatan', $order->notes, false);
        $letter->addSignatory('po_maker', 'Dibuat oleh');
        $letter->addSignatory('po_approver', 'Disetujui oleh');

        return $letter;
    }

    public static function deliveryNote(DeliveryNote $note): self
    {
        $note->loadMissing(['items', 'client', 'project', 'estimate', 'company.profile.address']);
        $letter = new self($note, 'surat-jalan');

        $letter->add('number', 'Nomor surat jalan', $note->number);
        $letter->add('date', 'Tanggal kirim', self::date($note->date));
        $letter->add('party', 'Klien', $note->client?->name);
        $letter->add('address', 'Alamat kirim', $note->address);
        $letter->add('recipient', 'Penerima', $note->recipient_name, false);
        $letter->add('phone', 'Telepon penerima', $note->recipient_phone, false);
        $letter->add('department', 'Departemen', $note->department, false);
        $letter->add('client_po_number', 'Nomor PO klien', $note->client_po_number, false);
        $letter->add('project', 'Proyek', $note->project?->name, false);
        $letter->add('quotation', 'Penawaran', $note->estimate?->estimate_number, false);
        $letter->add('shipping_method', 'Metode pengiriman', $note->shipping_method, false);
        $letter->add('driver', 'Pengemudi', $note->driver_name, false);
        $letter->add('vehicle', 'Nomor polisi', $note->vehicle_number, false);

        foreach ($note->items as $item) {
            /** @var DeliveryNoteItem $item */
            $letter->addItem([
                'code' => $item->code,
                'name' => $item->description,
                'quantity' => Quantity::format($item->quantity),
                'unit' => $item->unit,
                'condition' => $item->condition,
            ]);
        }

        $letter->add('notes', 'Catatan', $note->notes, false);
        $letter->addSignatory('delivery', 'Pengirim');

        return $letter;
    }

    private function add(string $key, string $label, ?string $value, bool $isRequired = true): void
    {
        $this->fields[$key] = ['label' => $label, 'value' => filled($value) ? trim($value) : null, 'required' => $isRequired];
    }

    /**
     * @param  array<string, ?string>  $item
     */
    private function addItem(array $item): void
    {
        $this->items[] = $item;
        $number = count($this->items);

        $this->add("item-{$number}", "Barang {$number}", implode(', ', array_filter([
            $item['code'] ?? null,
            $item['name'],
            trim("{$item['quantity']} {$item['unit']}"),
            isset($item['price']) ? "@ {$item['price']}" : null,
            $item['condition'] ?? null,
        ])));
    }

    private function addTotals(?string $currency, int $subtotal, int $discount, int $tax, ?string $taxRate, int $total, string $netLabel = 'Subtotal'): void
    {
        $rows = [
            ['label' => $discount > 0 || $tax === 0 ? 'Subtotal' : $netLabel, 'value' => $subtotal, 'show' => $discount > 0 || $tax > 0],
            ['label' => 'Diskon', 'value' => $discount, 'show' => $discount > 0],
            ['label' => $netLabel, 'value' => $subtotal - $discount, 'show' => $discount > 0 && $tax > 0],
            ['label' => trim('PPN ' . ($taxRate ? str_replace('.', ',', $taxRate) . '%' : '')), 'value' => $tax, 'show' => $tax > 0],
            ['label' => 'Grand total', 'value' => $total, 'show' => true],
        ];

        foreach ($rows as $row) {
            if ($row['show']) {
                $this->totals[] = ['label' => $row['label'], 'value' => self::money($row['value'], $currency), 'strong' => $row['label'] === 'Grand total'];
            }
        }

        $this->add('total', 'Grand total', self::money($total, $currency));
    }

    private function addSignatory(string $key, string $label): void
    {
        $letter = $this->company->profile->letter ?? [];

        $this->add($key, $label, implode(', ', array_filter([$letter["{$key}_name"] ?? null, $letter["{$key}_title"] ?? null])), false);
    }

    /**
     * @return array{name: ?string, title: ?string}
     */
    public function signatory(string $key): array
    {
        $letter = $this->company->profile->letter ?? [];

        return ['name' => $letter["{$key}_name"] ?? null, 'title' => $letter["{$key}_title"] ?? null];
    }

    public function value(string $key): ?string
    {
        return $this->fields[$key]['value'] ?? null;
    }

    /**
     * Isian di badan surat, ditandai supaya bisa ditunjuk dari daftar periksa.
     */
    public function mark(string $key, ?string $text = null): HtmlString
    {
        $text ??= $this->value($key);

        if (blank($text)) {
            return new HtmlString('<mark class="missing" data-field="' . e($key) . '">[' . e($this->fields[$key]['label'] ?? $key) . ' belum diisi]</mark>');
        }

        return new HtmlString('<mark data-field="' . e($key) . '">' . nl2br(e($text)) . '</mark>');
    }

    /**
     * @return array<string, array{label: string, value: ?string, required: bool}>
     */
    public function checklist(): array
    {
        return array_filter($this->fields, static fn (array $field) => $field['value'] !== null || $field['required']);
    }

    /**
     * @return list<string>
     */
    public function missing(): array
    {
        $missing = array_column(array_filter($this->checklist(), static fn (array $field) => $field['value'] === null), 'label');

        return $this->items ? $missing : [...$missing, 'Daftar barang'];
    }

    /**
     * Berubah kalau ada isi surat yang berubah, sehingga surat yang sudah diubah harus diperiksa ulang.
     */
    public function hash(): string
    {
        return hash('sha256', json_encode([$this->checklist(), $this->items, $this->totals], JSON_THROW_ON_ERROR));
    }

    public function isChecked(): bool
    {
        return $this->record->checked_hash === $this->hash() && ! $this->missing();
    }

    public function markAsChecked(): void
    {
        $this->record->forceFill(['checked_hash' => $this->hash()])->saveQuietly();
    }

    public function editUrl(): ?string
    {
        $resource = match ($this->type) {
            'penawaran' => EstimateResource::class,
            'po' => PurchaseOrderResource::class,
            default => DeliveryNoteResource::class,
        };

        return $this->record instanceof Estimate || $this->record->isEditable()
            ? $resource::getUrl('edit', ['record' => $this->record], panel: 'company', tenant: $this->company)
            : null;
    }

    private static function date(?Carbon $date): ?string
    {
        return $date?->locale('id')->translatedFormat('j F Y');
    }

    private static function money(int | string | null $cents, ?string $currency): string
    {
        return CurrencyConverter::formatCentsToMoney((int) $cents, $currency);
    }

    private static function address(?object $address): ?string
    {
        if (! $address?->address_line_1) {
            return null;
        }

        return implode("\n", $address->address_string);
    }
}
