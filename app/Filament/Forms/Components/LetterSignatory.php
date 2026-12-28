<?php

namespace App\Filament\Forms\Components;

use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/**
 * Nama dan jabatan penanda tangan untuk satu surat. Isian awalnya dari pengaturan perusahaan.
 */
class LetterSignatory
{
    /**
     * @param  array<string, string>  $signatories
     * @return list<Component>
     */
    public static function fields(array $signatories): array
    {
        $fields = [];

        foreach ($signatories as $key => $label) {
            $fields[] = self::field("{$key}_name", $label);
            $fields[] = self::field("{$key}_title", 'Jabatan ' . mb_strtolower($label));
        }

        $fields[] = Toggle::make('letter.with_signature')
            ->label('Bubuhkan gambar tanda tangan dan stempel')
            ->helperText(static fn () => 'Hanya muncul di atas nama ' . self::setting('signature_name') . '.')
            ->visible(static fn () => filled(self::setting('signature_image')) && filled(self::setting('signature_name')))
            ->columnSpanFull();

        return $fields;
    }

    private static function field(string $key, string $label): TextInput
    {
        return TextInput::make("letter.{$key}")
            ->label($label)
            ->maxLength(120)
            ->default(static fn () => self::setting($key))
            ->afterStateHydrated(static function (TextInput $component, ?string $state) use ($key) {
                $component->state($state ?? self::setting($key));
            });
    }

    private static function setting(string $key): ?string
    {
        return auth()->user()?->currentCompany?->profile?->letter[$key] ?? null;
    }
}
