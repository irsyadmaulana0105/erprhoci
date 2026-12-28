<?php

namespace App\Filament\Forms\Components;

use App\Support\LetterNumber;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Nomor surat yang terisi sendiri selama masih draf dan terkunci setelah suratnya dikirim.
 */
class LetterNumberInput extends TextInput
{
    protected function setUp(): void
    {
        parent::setUp();

        $isLocked = static fn (?Model $record): bool => $record?->exists && LetterNumber::isLocked($record);

        $this
            ->default(static fn (string $model) => LetterNumber::suggest($model))
            ->required()
            ->maxLength(50)
            ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', auth()->user()->current_company_id))
            ->validationMessages(['unique' => 'Nomor ini sudah dipakai. Tekan tombol nomor otomatis untuk memakai nomor berikutnya.'])
            ->disabled($isLocked)
            ->helperText(static fn (?Model $record) => $isLocked($record) ? 'Terkunci karena surat sudah dikirim.' : 'Terisi otomatis selama masih draf.')
            ->suffixAction(
                Action::make('useNextNumber')
                    ->label('Pakai nomor otomatis')
                    ->icon('heroicon-m-arrow-path')
                    ->hidden($isLocked)
                    ->action(static fn (self $component, string $model) => $component->state(LetterNumber::suggest($model)))
            )
            ->hintAction(
                Action::make('showNumbers')
                    ->label('Lihat nomor')
                    ->modalHeading('Nomor yang sudah dipakai')
                    ->modalDescription('20 surat terakhir. Nomor draf masih bisa diganti, nomor terkirim terkunci.')
                    ->modalWidth(MaxWidth::TwoExtraLarge)
                    ->modalContent(static fn (string $model) => view('filament.company.rochi.letter-numbers', ['rows' => LetterNumber::recent($model)]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
            );
    }
}
