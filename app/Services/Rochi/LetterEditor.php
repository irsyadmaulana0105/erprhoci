<?php

namespace App\Services\Rochi;

use App\Concerns\ManagesLineItems;
use App\Enums\Accounting\DocumentDiscountMethod;
use App\Models\Accounting\DocumentLineItem;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\PurchaseOrder;
use App\Models\Rochi\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan perubahan yang diketik langsung di pratinjau surat ke dokumen aslinya, lalu menghitung ulang totalnya.
 */
class LetterEditor
{
    use ManagesLineItems;

    private const MAX_AMOUNT = 9_999_999_999_999;

    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, array<string, int>> */
    private array $limits = [];

    /**
     * @param  array<string, ?string>  $changes
     */
    public function apply(Letter $letter, array $changes): void
    {
        $this->errors = [];
        $record = $letter->record;
        $extra = $record->letter ?? [];
        $days = $letter->validityDays();

        // Tanggal didahulukan karena masa berlaku dihitung dari tanggal surat.
        uksort($changes, static fn (string $a, string $b) => ($b === 'date') <=> ($a === 'date'));

        foreach ($changes as $key => $value) {
            $value = trim(str_replace(["\r\n", "\r", "\u{A0}"], ["\n", "\n", ' '], (string) $value));

            match (true) {
                $key === 'validity' => $this->changeValidity($letter, $value, $extra),
                str_starts_with($key, 'item.') => $this->changeItem($letter, $key, $value),
                str_starts_with($key, 'text.') => $this->changeText($letter, substr($key, 5), $value, $extra),
                str_starts_with($key, 'sign.') => $this->changeSignatory($letter, substr($key, 5), $value, $extra),
                default => $this->changeField($letter, $key, $value, $extra),
            };
        }

        if ($record instanceof Estimate && isset($changes['date']) && ! isset($changes['validity']) && $days && ! $this->errors) {
            $record->expiration_date = $record->date->copy()->addDays($days);
        }

        if ($record instanceof PurchaseOrder && $record->expected_date && $record->date && $record->expected_date->lt($record->date)) {
            $this->errors[isset($changes['expected_date']) ? 'expected_date' : 'date'] = 'Batas pengiriman tidak boleh sebelum tanggal PO.';
        }

        if ($this->errors) {
            throw ValidationException::withMessages($this->errors);
        }

        DB::transaction(function () use ($letter, $record, $extra) {
            foreach ($letter->lines as $line) {
                $line->save();
            }

            $record->letter = array_filter($extra, static fn (mixed $value) => $value !== null && $value !== []) ?: null;
            $record->save();

            $this->recalculate($record);
        });
    }

    private function changeField(Letter $letter, string $key, string $value, array &$extra): void
    {
        $field = $letter->field($key);
        abort_unless($field && $field['editable'], 422, 'Bagian surat ini tidak bisa diubah dari sini.');

        if ($value === '' && $field['required']) {
            $this->errors[$key] = "{$field['label']} wajib diisi.";

            return;
        }

        if ($field['column'] === null) {
            if ($this->isShortEnough($key, $value, 1000)) {
                $extra[$key] = $value === (string) $field['base'] ? null : $value;
            }

            return;
        }

        if (in_array($field['column'], ['date', 'expected_date'], true)) {
            if ($value !== '' && ! Carbon::canBeCreatedFromFormat($value, 'Y-m-d')) {
                $this->errors[$key] = "{$field['label']} belum berupa tanggal.";

                return;
            }

            $letter->record->setAttribute($field['column'], $value ?: null);

            return;
        }

        if ($key === 'number' && ! $this->isNumberFree($letter, $field['column'], $value)) {
            return;
        }

        if ($this->isShortEnough($key, $value, $this->limit($letter->record, $field['column']))) {
            $value = $this->restorePlaceholders($letter, $value, (string) $letter->record->getAttribute($field['column']));
            $letter->record->setAttribute($field['column'], $value === '' ? null : $value);
        }
    }

    private function isNumberFree(Letter $letter, string $column, string $value): bool
    {
        if ($letter->hasLockedNumber()) {
            $this->errors['number'] = 'Nomor surat yang sudah dikirim tidak bisa diganti.';
        } elseif ($letter->record->newQuery()->where($column, $value)->whereKeyNot($letter->record->getKey())->exists()) {
            $this->errors['number'] = "Nomor {$value} sudah dipakai surat lain.";
        }

        return ! isset($this->errors['number']);
    }

    /**
     * Angka hari di kalimat masa berlaku ikut mengubah tanggal berakhirnya penawaran.
     */
    private function changeValidity(Letter $letter, string $value, array &$extra): void
    {
        abort_unless($letter->record instanceof Estimate, 422);

        if (! $this->isShortEnough('validity', $value, 500)) {
            return;
        }

        if (preg_match('/\b(\d{1,4})(?=\s*(?:\([^)]*\)\s*)?hari\b)/iu', $value, $match, PREG_OFFSET_CAPTURE)) {
            $days = (int) $match[1][0];

            if ($days < 1 || $days > 365) {
                $this->errors['validity'] = 'Masa berlaku harus antara 1 dan 365 hari.';

                return;
            }

            $letter->record->expiration_date = $letter->record->date?->copy()->addDays($days);
            $value = substr_replace($value, '{hari}', $match[1][1], strlen($match[1][0]));
        }

        $extra['texts']['validity'] = $value;
        $this->dropDefault($letter, 'validity', $extra);
    }

    private function changeText(Letter $letter, string $key, string $value, array &$extra): void
    {
        abort_unless($letter->hasText($key), 422, 'Bagian surat ini tidak bisa diubah dari sini.');

        if ($this->isShortEnough("text.{$key}", $value, 2000)) {
            $extra['texts'][$key] = $this->restorePlaceholders($letter, $value, $letter->rawText($key) . $letter->defaultText($key));
            $this->dropDefault($letter, $key, $extra);
        }
    }

    private function changeSignatory(Letter $letter, string $key, string $value, array &$extra): void
    {
        abort_unless(preg_match('/^(quotation|po_maker|po_approver|delivery)_(name|title)$/', $key), 422);

        if ($this->isShortEnough("sign.{$key}", $value, 120)) {
            $extra[$key] = $value;
        }
    }

    private function changeItem(Letter $letter, string $key, string $value): void
    {
        [, $index, $field] = [...explode('.', $key), null, null];
        $line = $letter->lines[(int) $index] ?? null;

        $columns = match (true) {
            $line instanceof DocumentLineItem => ['name' => 'name', 'detail' => 'description', 'quantity' => 'quantity', 'unit' => 'unit', 'price' => 'unit_price'],
            $line instanceof PurchaseOrderItem => ['name' => 'description', 'detail' => 'specification', 'code' => 'code', 'quantity' => 'quantity', 'unit' => 'unit', 'price' => 'unit_price'],
            default => ['name' => 'description', 'code' => 'code', 'quantity' => 'quantity', 'unit' => 'unit', 'condition' => 'condition'],
        };
        $column = $columns[$field] ?? null;

        abort_unless($line && $column && ctype_digit((string) $index), 422, 'Bagian surat ini tidak bisa diubah dari sini.');

        if ($field === 'quantity' || $field === 'price') {
            $number = self::parseNumber($value);
            $isPrice = $field === 'price';
            $precision = $isPrice ? currency($letter->record->currency_code ?: 'IDR')->getPrecision() : 0;

            if ($number === null || ($isPrice ? $number < 0 : $number < 0.01) || $number > ($isPrice ? self::MAX_AMOUNT : 9_999_999_999)) {
                $this->errors[$key] = ($isPrice ? 'Harga' : 'Jumlah') . ' baris ' . ((int) $index + 1) . ' belum berupa angka yang benar.';

                return;
            }

            $line->setAttribute($column, $isPrice ? (int) round($number * 10 ** $precision) : $number);

            return;
        }

        if ($value === '' && $field === 'name') {
            $this->errors[$key] = 'Nama barang baris ' . ((int) $index + 1) . ' wajib diisi.';

            return;
        }

        if (! $this->isShortEnough($key, $value, $this->limit($line, $column))) {
            return;
        }

        // Baris lama menyimpan nama dan spesifikasi jadi satu, jadi dipisah dulu sebelum salah satunya diganti.
        if ($line instanceof DocumentLineItem && blank($line->name) && in_array($field, ['name', 'detail'], true)) {
            ['name' => $line->name, 'detail' => $line->description] = $line->letterText();
        }

        $line->setAttribute($column, $value === '' ? null : $value);
    }

    /**
     * Menerima penulisan Indonesia (10.000.000 atau 1,5) dan angka biasa (1.5).
     */
    public static function parseNumber(string $value): ?float
    {
        $value = preg_replace('/^(rp\.?|idr)|\s+/i', '', trim($value));

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
            $value = str_replace('.', '', $value);
        } elseif (preg_match('/^\d{1,3}(,\d{3}){2,}(\.\d+)?$/', $value)) {
            $value = str_replace(',', '', $value);
        }

        $value = str_replace(',', '.', $value);

        return preg_match('/^\d+(\.\d+)?$/', $value) ? (float) $value : null;
    }

    /**
     * Nama klien dan kontak yang tidak diubah disimpan lagi sebagai isian otomatis, supaya ikut berganti kalau kliennya diganti.
     */
    private function restorePlaceholders(Letter $letter, string $value, string $source): string
    {
        foreach ($letter->placeholders() as $placeholder => $text) {
            if (str_contains($source, $placeholder)) {
                $value = str_replace($text, $placeholder, $value);
            }
        }

        return $value;
    }

    private function dropDefault(Letter $letter, string $key, array &$extra): void
    {
        if ($extra['texts'][$key] === $letter->defaultText($key)) {
            unset($extra['texts'][$key]);
        }
    }

    private function isShortEnough(string $key, string $value, int $limit): bool
    {
        if (mb_strlen($value) > $limit) {
            $this->errors[$key] = "Terlalu panjang, maksimal {$limit} huruf.";

            return false;
        }

        return true;
    }

    private function limit(Model $model, string $column): int
    {
        $this->limits[$model->getTable()] ??= collect(Schema::getColumns($model->getTable()))
            ->mapWithKeys(static fn (array $info) => [$info['name'] => preg_match('/char\((\d+)\)/', $info['type'], $match) ? (int) $match[1] : 2000])
            ->all();

        return $this->limits[$model->getTable()][$column] ?? 255;
    }

    private function recalculate(Model $record): void
    {
        if ($record instanceof PurchaseOrder) {
            $record->recalculateTotals();
        }

        if ($record instanceof Estimate) {
            $method = DocumentDiscountMethod::parse($record->discount_method) ?? DocumentDiscountMethod::PerLineItem;

            $record->lineItems()->get()->each(fn (DocumentLineItem $line) => $this->updateLineItemTotals($line, $method));
            $record->updateQuietly($this->updateDocumentTotals($record, [
                'discount_method' => $method,
                'discount_computation' => $record->discount_computation,
                'discount_rate' => $record->discount_rate,
            ]));
        }
    }
}
