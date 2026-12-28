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
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * Data satu surat beserta daftar yang harus dicocokkan orang sebelum surat dicetak.
 *
 * Isian yang tidak punya kolom sendiri, misalnya nama PT khusus untuk satu surat, disimpan di kolom `letter` milik dokumennya.
 */
class Letter
{
    /** @var array<string, array{label: string, value: ?string, required: bool, column: ?string, base: ?string, editable: bool}> */
    private array $fields = [];

    /** @var list<array<string, ?string>> */
    public array $items = [];

    /** @var list<DocumentLineItem | PurchaseOrderItem | DeliveryNoteItem> */
    public array $lines = [];

    /** @var list<array{key: string, label: string, value: string, strong: bool}> */
    public array $totals = [];

    public bool $isEditing = false;

    public readonly Company $company;

    /** @var array<string, string> */
    private array $defaultTexts;

    private string $taxRate = '';

    private function __construct(public readonly Estimate | PurchaseOrder | DeliveryNote $record, public readonly string $type)
    {
        $this->company = $record->company;
        $this->defaultTexts = [...LetterText::defaults($type), ...$this->letterheadTexts()];
    }

    public static function for(Estimate | PurchaseOrder | DeliveryNote $record): self
    {
        return match (true) {
            $record instanceof Estimate => self::quotation($record),
            $record instanceof PurchaseOrder => self::purchaseOrder($record),
            default => self::deliveryNote($record),
        };
    }

    /**
     * Kop dan kaki surat diambil dari pengaturan perusahaan. Yang diketik di surat hanya mengganti kop surat itu.
     *
     * @return array<string, string>
     */
    private function letterheadTexts(): array
    {
        $profile = $this->company->profile;
        $name = mb_strtoupper($this->company->name);
        $texts = ['head_name' => $name, 'head_legal' => mb_strtoupper((string) ($profile->letter['legal_name'] ?? ''))];

        foreach ($profile?->letterOffices() ?? [] as $index => $office) {
            $texts["head_office_{$index}_label"] = $office['title'] . ($office['text'] ? ':' : '');
            $texts["head_office_{$index}"] = (string) $office['text'];
        }

        if (! isset($texts['head_office_0_label']) && $profile?->address && ! $profile->address->isIncomplete()) {
            $texts['head_office_0'] = implode(', ', $profile->address->address_string);
        }

        $contacts = [
            'phone' => ['WhatsApp:', implode(' / ', array_filter([$profile?->whatsapp, $profile?->phone_number]))],
            'email' => ['Email:', $profile?->email],
            'instagram' => ['Instagram:', $profile?->instagram ? "@{$profile->instagram}" : null],
            'facebook' => ['Facebook:', $profile?->facebook],
        ];

        foreach (array_filter($contacts, static fn (array $contact) => filled($contact[1])) as $key => [$label, $value]) {
            $texts["head_{$key}_label"] = $label;
            $texts["head_{$key}"] = $value;
        }

        return array_filter([...$texts, 'foot_name' => $name, 'foot' => (string) ($profile->letter['footer'] ?? ''), 'sign_company' => $name], filled(...));
    }

    /**
     * Baris kop: tiap baris berisi satu atau dua pasang keterangan dan isinya.
     *
     * @return list<list<string>>
     */
    public function letterheadLines(): array
    {
        $offices = array_map(static fn (int $index) => ["head_office_{$index}"], range(0, 9));
        $lines = [...$offices, ['head_phone', 'head_email'], ['head_instagram', 'head_facebook']];

        return array_values(array_filter(array_map(fn (array $keys) => array_values(array_filter($keys, fn (string $key) => $this->prints("{$key}_label") || $this->prints($key))), $lines)));
    }

    /**
     * Kalimat yang dikosongkan tidak dicetak, tetapi tetap muncul saat surat diubah.
     */
    public function prints(string $key): bool
    {
        return $this->hasText($key) && ($this->isEditing || filled($this->rawText($key)));
    }

    public static function quotation(Estimate $estimate): self
    {
        $estimate->loadMissing(['client.billingAddress', 'client.primaryContact', 'lineItems.offering', 'lineItems.adjustments', 'company.profile.address']);
        $letter = new self($estimate, 'penawaran');
        $client = $estimate->client;

        $letter->add('number', 'Nomor surat', $estimate->estimate_number, column: 'estimate_number');
        $letter->add('date', 'Tanggal', self::date($estimate->date), column: 'date');
        $letter->add('city', 'Kota surat', self::city($letter->company->profile?->address?->city), false);
        $letter->add('attachment', 'Lampiran', '-', false);
        $letter->add('subject', 'Perihal', $estimate->subject, column: 'subject');
        $letter->add('attention', 'Ditujukan kepada', $estimate->attention ?? $client?->primaryContact?->full_name, false, 'attention');
        $letter->add('party', 'Klien', $client?->name);
        $letter->add('address', 'Alamat klien', self::address($client?->billingAddress), false);
        $letter->add('reference', 'Nomor referensi', $estimate->reference_number, false, 'reference_number');

        foreach ($estimate->lineItems->sortBy('line_number')->values() as $line) {
            /** @var DocumentLineItem $line */
            $letter->addItem([
                ...$line->letterText(),
                'quantity' => Quantity::format($line->quantity),
                'unit' => $line->unit ?? $line->offering?->unit,
                'price' => self::money($line->getRawOriginal('unit_price'), $estimate->currency_code),
                'total' => self::money($line->getRawOriginal('subtotal'), $estimate->currency_code),
            ], $line);
        }

        $rates = $estimate->lineItems->flatMap->adjustments
            ->filter(static fn ($adjustment) => $adjustment->category->isTax() && $adjustment->computation->isPercentage())
            ->pluck('rate')->unique();

        $letter->addTotals($estimate->currency_code, $estimate->subtotal, $estimate->discount_total, $estimate->tax_total, $rates->count() === 1 ? $rates->first() : null, $estimate->total, 'GRAND TOTAL');

        $letter->add('validity', 'Masa berlaku', $letter->validityDays() ? $letter->fillIn($letter->rawText('validity')) : null, false);

        foreach (LetterText::NOTE_LABELS as $key => $label) {
            $letter->add($key, $label, $letter->fillIn((string) $estimate->getAttribute($key)), false, $key);
        }

        $letter->add('terms', 'Syarat tambahan', $estimate->terms, false, 'terms');
        $letter->addSignatory('quotation', 'Penanda tangan');

        return $letter;
    }

    public static function purchaseOrder(PurchaseOrder $order): self
    {
        $order->loadMissing(['items', 'vendor.address', 'vendor.contact', 'project', 'company.profile.address']);
        $letter = new self($order, 'po');
        $vendor = $order->vendor;

        $letter->add('number', 'Nomor PO', $order->number, column: 'number');
        $letter->add('date', 'Tanggal PO', self::date($order->date), column: 'date');
        $letter->add('party', 'Pemasok', $vendor?->name);
        $letter->add('address', 'Alamat pemasok', self::address($vendor?->address), false);
        $letter->add('attention', 'PIC pemasok', $order->attention ?? $vendor?->contact?->full_name, false, 'attention');
        $letter->add('phone', 'Telepon pemasok', $vendor?->contact?->first_available_phone, false);
        $letter->add('email', 'Email pemasok', $vendor?->contact?->email, false);
        $letter->add('quote_reference', 'Ref. penawaran', $order->quote_reference, false, 'quote_reference');
        $letter->add('project', 'Proyek', $order->project?->name, false);
        $letter->add('expected_date', 'Batas pengiriman', self::date($order->expected_date), false, 'expected_date');
        $letter->add('payment_terms', 'Syarat pembayaran', $order->payment_terms, false, 'payment_terms');
        $letter->add('delivery_address', 'Alamat pengiriman', $order->delivery_address, false, 'delivery_address');

        foreach ($order->items as $item) {
            /** @var PurchaseOrderItem $item */
            $letter->addItem([
                'code' => $item->code,
                'name' => $item->description,
                'detail' => $item->specification,
                'quantity' => Quantity::format($item->quantity),
                'unit' => $item->unit,
                'price' => self::money($item->unit_price, $order->currency_code),
                'total' => self::money($item->amount(), $order->currency_code),
            ], $item);
        }

        $letter->addTotals($order->currency_code, $order->subtotal, $order->discount_total, $order->tax_total, (string) (float) $order->tax_rate, $order->total, 'GRAND TOTAL (' . ($order->currency_code ?: 'IDR') . ')');
        $letter->add('notes', 'Catatan', $order->notes, false, 'notes');
        $letter->addSignatory('po_maker', 'Dibuat oleh');
        $letter->addSignatory('po_approver', 'Disetujui oleh');

        if (! $order->quote_reference) {
            $letter->defaultTexts['opening'] = 'Bersama ini kami menerbitkan Purchase Order (PO) untuk pengadaan barang/jasa dengan rincian sebagai berikut:';
        }

        return $letter;
    }

    public static function deliveryNote(DeliveryNote $note): self
    {
        $note->loadMissing(['items', 'client', 'project', 'estimate', 'company.profile.address']);
        $letter = new self($note, 'surat-jalan');

        $letter->add('number', 'Nomor surat jalan', $note->number, column: 'number');
        $letter->add('date', 'Tanggal kirim', self::date($note->date), column: 'date');
        $letter->add('party', 'Klien', $note->client?->name);
        $letter->add('address', 'Alamat kirim', $note->address, column: 'address');
        $letter->add('recipient', 'Penerima', $note->recipient_name, false, 'recipient_name');
        $letter->add('phone', 'Telepon penerima', $note->recipient_phone, false, 'recipient_phone');
        $letter->add('department', 'Departemen', $note->department, false, 'department');
        $letter->add('client_po_number', 'Nomor PO klien', $note->client_po_number, false, 'client_po_number');
        $letter->add('project', 'Proyek', $note->project?->name, false);
        $letter->add('quotation', 'Penawaran', $note->estimate?->estimate_number, false);
        $letter->add('shipping_method', 'Metode pengiriman', $note->shipping_method, false, 'shipping_method');
        $letter->add('driver', 'Pengemudi', $note->driver_name, false, 'driver_name');
        $letter->add('vehicle', 'Nomor polisi', $note->vehicle_number, false, 'vehicle_number');

        foreach ($note->items as $item) {
            /** @var DeliveryNoteItem $item */
            $letter->addItem([
                'code' => $item->code,
                'name' => $item->description,
                'quantity' => Quantity::format($item->quantity),
                'unit' => $item->unit,
                'condition' => $item->condition,
            ], $item);
        }

        $letter->add('notes', 'Catatan', $note->notes, false, 'notes');
        $letter->addSignatory('delivery', 'Pengirim');

        return $letter;
    }

    private function add(string $key, string $label, ?string $value, bool $isRequired = true, ?string $column = null, bool $isEditable = true): void
    {
        $base = filled($value) ? trim($value) : null;
        $changed = $column === null && $isEditable ? ($this->record->letter[$key] ?? null) : null;

        $this->fields[$key] = [
            'label' => $label,
            'value' => $changed === null ? $base : (trim($changed) ?: null),
            'required' => $isRequired,
            'column' => $column,
            'base' => $base,
            'editable' => $isEditable,
        ];
    }

    /**
     * @param  array<string, ?string>  $item
     */
    private function addItem(array $item, DocumentLineItem | PurchaseOrderItem | DeliveryNoteItem $line): void
    {
        $this->items[] = $item;
        $this->lines[] = $line;
        $number = count($this->items);

        $this->add("item-{$number}", "Barang {$number}", implode(', ', array_filter([
            $item['code'] ?? null,
            $item['name'],
            trim("{$item['quantity']} {$item['unit']}"),
            isset($item['price']) ? "@ {$item['price']}" : null,
            $item['condition'] ?? null,
        ])), isEditable: false);
    }

    private function addTotals(?string $currency, int $subtotal, int $discount, int $tax, ?string $taxRate, int $total, string $totalLabel): void
    {
        $this->taxRate = $taxRate ? str_replace('.', ',', $taxRate) . '%' : '';
        $rows = [
            ['key' => 'subtotal', 'label' => 'Subtotal', 'value' => $subtotal, 'show' => $discount > 0 || $tax > 0, 'strong' => false],
            ['key' => 'discount', 'label' => 'Diskon', 'value' => $discount, 'show' => $discount > 0, 'strong' => false],
            ['key' => 'tax', 'label' => trim("PPN {$this->taxRate}"), 'value' => $tax, 'show' => $tax > 0, 'strong' => false],
            ['key' => 'grand', 'label' => $totalLabel, 'value' => $total, 'show' => true, 'strong' => true],
        ];

        foreach ($rows as $row) {
            if ($row['show']) {
                $this->totals[] = ['key' => $row['key'], 'label' => $row['label'], 'value' => self::money($row['value'], $currency), 'strong' => $row['strong']];
            }
        }

        $symbol = in_array($currency, [null, '', 'IDR'], true) ? 'Rp' : $currency;
        $this->defaultTexts['total_grand'] = $totalLabel;
        $this->defaultTexts['col_price'] = "Harga Satuan ({$symbol})";
        $this->defaultTexts['col_total'] = "Total Harga ({$symbol})";
        $this->add('total', 'Grand total', self::money($total, $currency), isEditable: false);
    }

    private function addSignatory(string $key, string $label): void
    {
        $this->add($key, $label, implode(', ', array_filter($this->signatory($key))), false, isEditable: false);
    }

    /**
     * @return array{name: ?string, title: ?string}
     */
    public function signatory(string $key): array
    {
        $letter = [...($this->company->profile->letter ?? []), ...array_filter($this->record->letter ?? [], static fn (mixed $value) => $value !== null)];

        return ['name' => $letter["{$key}_name"] ?? null, 'title' => $letter["{$key}_title"] ?? null];
    }

    /**
     * Gambar tanda tangan dan stempel hanya dipakai kalau diminta di surat ini dan namanya memang milik penanda tangan itu.
     */
    public function signatureImage(string $key): ?string
    {
        $setting = $this->company->profile->letter ?? [];
        $path = $setting['signature_image'] ?? null;

        if (! ($this->record->letter['with_signature'] ?? false) || ! $path || blank($setting['signature_name'] ?? null)) {
            return null;
        }

        if (mb_strtolower(trim((string) $this->signatory($key)['name'])) !== mb_strtolower(trim($setting['signature_name'])) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:' . Storage::disk('local')->mimeType($path) . ';base64,' . base64_encode(Storage::disk('local')->get($path));
    }

    public function value(string $key): ?string
    {
        return $this->fields[$key]['value'] ?? null;
    }

    /**
     * @return array{label: string, value: ?string, required: bool, column: ?string, base: ?string, editable: bool}|null
     */
    public function field(string $key): ?array
    {
        return $this->fields[$key] ?? null;
    }

    /**
     * Isian kosong tidak dicetak, tetapi tetap muncul saat surat diubah supaya bisa diisi.
     */
    public function shows(string $key): bool
    {
        return $this->isEditing || $this->value($key) !== null;
    }

    /**
     * Isian di badan surat, ditandai supaya bisa ditunjuk dari daftar periksa.
     */
    public function mark(string $key, ?string $text = null): HtmlString
    {
        $text ??= $this->value($key);
        $field = $this->fields[$key] ?? null;

        if ($this->isEditing && ($field['editable'] ?? false)) {
            if (in_array($field['column'], ['date', 'expected_date'], true)) {
                return new HtmlString('<label class="date"><span data-placeholder="' . e($field['label']) . '">' . e($text) . '</span><input type="date" data-edit="' . e($key) . '" aria-label="' . e($field['label']) . '" value="' . e($this->record->getAttribute($field['column'])?->toDateString()) . '"></label>');
            }

            return $key === 'number' && $this->hasLockedNumber()
                ? new HtmlString(e($text))
                : $this->editable($key, $field['label'], e((string) $text), isSingleLine: $key === 'number' || $key === 'city');
        }

        if (blank($text)) {
            return new HtmlString('<mark class="missing" data-field="' . e($key) . '">[' . e($field['label'] ?? $key) . ' belum diisi]</mark>');
        }

        return new HtmlString('<mark data-field="' . e($key) . '">' . nl2br(e($text)) . '</mark>');
    }

    /**
     * Kalimat baku surat. Nama klien, perusahaan, dan kontak dicetak tebal seperti di template.
     */
    public function text(string $key): HtmlString
    {
        $raw = $this->rawText($key);

        $values = array_map(e(...), $this->placeholders());

        foreach (['{klien}', '{perusahaan}'] as $name) {
            $values[$name] = "<strong>{$values[$name]}</strong>";
        }

        $values['{kontak}'] = preg_replace('/(email|WhatsApp) (.+?)(?= atau |$)/', '$1 <strong class="$1">$2</strong>', $values['{kontak}']);
        $html = trim(strtr(e($raw), $values));

        return $this->isEditing ? $this->editable("text.{$key}", 'Teks surat', $html) : new HtmlString(nl2br($html));
    }

    /**
     * Baris `new` dipakai sebagai contoh untuk baris yang ditambahkan di halaman ubah surat.
     */
    public function item(int | string $index, string $field): HtmlString
    {
        $text = $index === 'new' ? ($field === 'quantity' ? '1' : null) : ($this->items[$index][$field] ?? null);

        if ($this->isEditing) {
            $label = ['name' => 'Nama barang', 'detail' => 'Spesifikasi', 'code' => 'Kode', 'quantity' => 'Jumlah', 'unit' => 'Satuan', 'price' => 'Harga satuan', 'condition' => 'Keterangan'][$field];

            return $this->editable("item.{$index}.{$field}", $label . ' baris ' . ($index === 'new' ? 'baru' : $index + 1), e((string) $text), $label, ! in_array($field, ['detail', 'condition'], true));
        }

        return $field === 'name' ? $this->mark('item-' . ($index + 1), $text) : new HtmlString(nl2br(e((string) $text)));
    }

    public function signatoryText(string $key, string $part): HtmlString
    {
        $text = $this->signatory($key)[$part];

        if ($this->isEditing) {
            return $this->editable("sign.{$key}_{$part}", ($this->fields[$key]['label'] ?? '') . ($part === 'name' ? ', nama' : ', jabatan'), e((string) $text), $part === 'name' ? 'Nama' : 'Jabatan', true);
        }

        return $part === 'name' && filled($text) ? $this->mark($key, $text) : new HtmlString(e((string) $text));
    }

    private function editable(string $key, string $label, string $html, ?string $placeholder = null, bool $isSingleLine = false): HtmlString
    {
        return new HtmlString('<span class="edit" contenteditable="plaintext-only" role="textbox" ' . ($isSingleLine ? 'data-single' : 'aria-multiline="true"') . ' tabindex="0" data-edit="' . e($key) . '" aria-label="' . e($label) . '" data-placeholder="' . e($placeholder ?? $label) . '">' . $html . '</span>');
    }

    public function rawText(string $key): string
    {
        return $this->record->letter['texts'][$key] ?? $this->defaultText($key);
    }

    public function defaultText(string $key): string
    {
        return $key === 'validity' ? LetterText::VALIDITY : ($this->defaultTexts[$key] ?? '');
    }

    public function hasText(string $key): bool
    {
        return $key === 'validity' || isset($this->defaultTexts[$key]);
    }

    public function validityDays(): ?int
    {
        return $this->record instanceof Estimate && $this->record->date && $this->record->expiration_date
            ? (int) $this->record->date->diffInDays($this->record->expiration_date) ?: null
            : null;
    }

    public function hasLockedNumber(): bool
    {
        return $this->isSent();
    }

    public function isSent(): bool
    {
        return $this->record instanceof Estimate ? $this->record->hasBeenSent() : ! $this->record->isEditable();
    }

    /**
     * @return array<string, string>
     */
    public function placeholders(): array
    {
        $profile = $this->company->profile;
        $contacts = array_filter([$profile?->email ? "email {$profile->email}" : null, $profile?->whatsapp ? "WhatsApp {$profile->whatsapp}" : null]);

        return [
            '{klien}' => $this->value('party') ?? 'Bapak/Ibu',
            '{perusahaan}' => $this->company->name,
            '{kontak}' => implode(' atau ', $contacts) ?: 'penanggung jawab surat ini',
            '{hari}' => (string) $this->validityDays(),
            '{kota}' => $this->record instanceof Estimate ? (self::city($this->record->client?->billingAddress?->city) ?: 'lokasi klien') : '',
            '{ppn}' => $this->taxRate,
        ];
    }

    public function fillIn(string $text): string
    {
        return strtr($text, $this->placeholders());
    }

    /**
     * @return array<string, array{label: string, value: ?string, required: bool}>
     */
    public function checklist(): array
    {
        $shown = array_filter($this->fields, static fn (array $field, string $key) => $key !== 'city' && $field['value'] !== '-' && ($field['value'] !== null || $field['required']), ARRAY_FILTER_USE_BOTH);

        return array_map(static fn (array $field) => ['label' => $field['label'], 'value' => $field['value'], 'required' => $field['required']], $shown);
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
        return hash('sha256', json_encode([$this->checklist(), $this->items, array_map(static fn (array $row) => Arr::except($row, 'key'), $this->totals), $this->record->letter ?: null], JSON_THROW_ON_ERROR));
    }

    public function isChecked(): bool
    {
        return $this->record->checked_hash === $this->hash() && ! $this->missing();
    }

    public function markAsChecked(): void
    {
        $this->record->forceFill(['checked_hash' => $this->hash()])->saveQuietly();
    }

    public function canBeEdited(): bool
    {
        return (bool) auth()->user()?->can('update', $this->record);
    }

    public function editUrl(): ?string
    {
        $resource = match ($this->type) {
            'penawaran' => EstimateResource::class,
            'po' => PurchaseOrderResource::class,
            default => DeliveryNoteResource::class,
        };

        return $this->canBeEdited()
            ? $resource::getUrl('edit', ['record' => $this->record], panel: 'company', tenant: $this->company)
            : null;
    }

    public function printUrl(array $query = []): string
    {
        $name = ['penawaran' => 'quotation', 'po' => 'purchase-order', 'surat-jalan' => 'delivery-note'][$this->type];

        return route("rochi.print.{$name}", ['id' => $this->record->id, ...$query]);
    }

    private static function date(?Carbon $date): ?string
    {
        return $date?->locale('id')->translatedFormat('j F Y');
    }

    /**
     * Angka di surat selalu ditulis cara Indonesia, tanpa simbol karena mata uangnya sudah ada di judul kolom.
     */
    private static function money(int | string | null $cents, ?string $currency): string
    {
        $precision = currency($currency ?: 'IDR')->getPrecision();
        $amount = (int) $cents / 10 ** $precision;

        return number_format($amount, fmod($amount, 1) ? $precision : 0, ',', '.');
    }

    private static function city(?string $city): string
    {
        return trim((string) preg_replace('/^(?:kab\.|kabupaten|kota(?:\s+adm(?:\.|inistrasi))?)\s+/i', '', (string) $city));
    }

    private static function address(?object $address): ?string
    {
        if (! $address?->address_line_1) {
            return null;
        }

        return implode("\n", $address->address_string);
    }
}
