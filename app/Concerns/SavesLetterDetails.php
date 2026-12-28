<?php

namespace App\Concerns;

use App\Support\LetterNumber;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * Menjaga nomor surat tetap unik dan menggabungkan isian khusus surat dengan yang diketik di pratinjau.
 */
trait SavesLetterDetails
{
    #[Locked]
    public ?string $suggestedNumber = null;

    abstract protected function numberField(): string;

    public function mountSavesLetterDetails(): void
    {
        $this->suggestedNumber = $this->data[$this->numberField()] ?? null;
    }

    /**
     * Nomor otomatis bisa keburu dipakai orang lain selama formulir ini terbuka. Nomor yang diketik sendiri tidak diganti.
     */
    protected function beforeValidate(): void
    {
        if ($this->getRecord()?->exists) {
            return;
        }

        $field = $this->numberField();
        $number = $this->data[$field] ?? null;
        $model = static::getResource()::getModel();

        if (filled($number) && ! ($number === $this->suggestedNumber && $model::query()->where($field, $number)->exists())) {
            return;
        }

        $this->data[$field] = $this->suggestedNumber = LetterNumber::suggest($model);

        if (filled($number)) {
            Notification::make()->title("Nomor {$number} sudah dipakai")->body("Surat ini memakai nomor berikutnya, {$this->data[$field]}.")->info()->send();
        }
    }

    protected function withLetterDetails(array $data, ?Model $record = null, ?string $partyField = null): array
    {
        $saved = $record->letter ?? [];

        // Formulir sudah memasang klien baru di record sebelum disimpan, jadi pembandingnya nilai dari database.
        // Nama dan alamat yang diubah khusus di surat lama tidak boleh terbawa ke klien baru.
        if ($partyField && $record && (int) $record->getOriginal($partyField) !== (int) ($data[$partyField] ?? 0)) {
            unset($saved['party'], $saved['address'], $saved['phone'], $saved['email']);
        }

        $data['letter'] = array_filter([...$saved, ...($data['letter'] ?? [])], static fn (mixed $value) => $value !== null) ?: null;

        return $data;
    }
}
