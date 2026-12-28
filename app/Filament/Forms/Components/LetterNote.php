<?php

namespace App\Filament\Forms\Components;

use App\Models\Setting\CompanyProfile;
use App\Services\Rochi\LetterText;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Satu catatan surat: pilih kalimat yang sudah jadi, lalu ubah seperlunya.
 */
class LetterNote
{
    public static function make(string $key): Group
    {
        $label = LetterText::NOTE_LABELS[$key];

        return Group::make([
            Select::make("{$key}_choice")
                ->label($label)
                ->placeholder('Pilih kalimat')
                ->options(static fn () => array_combine(LetterText::noteChoices($key), LetterText::noteChoices($key)))
                ->native(false)
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(static function (Set $set, ?string $state) use ($key) {
                    if (filled($state)) {
                        $set($key, $state);
                        $set("{$key}_choice", null);
                    }
                }),
            Textarea::make($key)
                ->label("{$label}, isi")
                ->hiddenLabel()
                ->default(static fn () => LetterText::noteChoices($key)[0])
                ->helperText($key === 'delivery_terms' ? '{kota} diganti otomatis dengan kota klien.' : null)
                ->rows(3)
                ->maxLength(500)
                ->hintAction(
                    Action::make("save_{$key}")
                        ->label('Simpan sebagai pilihan')
                        ->icon('heroicon-m-bookmark')
                        ->action(static fn (?string $state) => self::remember($key, $state))
                ),
        ]);
    }

    private static function remember(string $key, ?string $text): void
    {
        $text = Str::squish((string) $text);
        $choices = LetterText::noteChoices($key);

        if ($text === '' || in_array($text, $choices, true)) {
            Notification::make()->title($text === '' ? 'Tulis kalimatnya dulu' : 'Kalimat ini sudah ada di pilihan')->warning()->send();

            return;
        }

        /** @var CompanyProfile $profile */
        $profile = auth()->user()->currentCompany->profile;
        $letter = $profile->letter ?? [];
        $letter['note_presets'][$key] = implode("\n", [...$choices, $text]);
        $profile->update(['letter' => $letter]);

        Notification::make()->title('Kalimat disimpan sebagai pilihan')->body('Urutannya bisa diatur di Pengaturan, Identitas dan kop surat.')->success()->send();
    }
}
