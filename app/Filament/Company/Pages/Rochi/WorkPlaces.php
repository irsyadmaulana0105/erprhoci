<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Models\Company;
use App\Models\Rochi\WorkPlace;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class WorkPlaces extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/lokasi-absen';

    protected static ?string $title = 'Lokasi absen';

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static string $view = 'filament.company.rochi.work-places';

    public static function canAccess(): bool
    {
        $company = Filament::getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }

    public function getSubheading(): string
    {
        return WorkPlace::query()->exists()
            ? 'Karyawan dan magang hanya bisa absen masuk dan pulang di lokasi ini.'
            : 'Belum ada lokasi, jadi absen masih diterima dari mana saja.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('poster')->label('Cetak QR absen')->icon('heroicon-o-qr-code')->color('gray')->url(route('rochi.print.attendance-poster'), shouldOpenInNewTab: true),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static fn () => WorkPlace::query())
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama')->weight('medium'),
                Tables\Columns\TextColumn::make('radius')->label('Jarak yang diterima')->suffix(' m'),
                Tables\Columns\TextColumn::make('map')->label('Titik')->state('Lihat di peta')->url(static fn (WorkPlace $record) => $record->mapUrl(), shouldOpenInNewTab: true),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Tambah lokasi')
                    ->modalHeading('Tambah lokasi absen')
                    ->modalSubmitActionLabel('Simpan')
                    ->createAnother(false)
                    ->form(self::fields()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->modalHeading('Ubah lokasi absen')->modalSubmitActionLabel('Simpan')->form(self::fields()),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalHeading(static fn (WorkPlace $record) => "Hapus {$record->name}?")
                    ->modalDescription('Rekap absen lama tidak berubah. Kalau ini lokasi terakhir, absen kembali diterima dari mana saja.'),
            ])
            ->emptyStateIcon('heroicon-o-map-pin')
            ->emptyStateHeading('Belum ada lokasi absen')
            ->emptyStateDescription('Buka halaman ini dari HP di kantor, lalu tekan Tambah lokasi.');
    }

    private static function fields(): array
    {
        return [
            TextInput::make('name')->label('Nama')->placeholder('Misalnya Kantor utama')->required()->maxLength(100),
            View::make('filament.company.rochi.locate-button'),
            TextInput::make('latitude')->label('Latitude')->helperText('Angka pertama di Google Maps, misalnya -7.4478.')->required()->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->label('Longitude')->helperText('Angka kedua di Google Maps, misalnya 112.7183.')->required()->numeric()->minValue(-180)->maxValue(180),
            TextInput::make('radius')->label('Jarak yang diterima')->helperText('Dihitung dari titik ini. 100 m cukup untuk satu gedung dan halamannya.')->suffix('meter')->default(100)->required()->integer()->minValue(30)->maxValue(2000),
        ];
    }
}
