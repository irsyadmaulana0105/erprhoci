<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Models\Rochi\Holiday;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class Holidays extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/hari-libur';

    protected static ?string $title = 'Hari libur';

    protected static ?string $navigationIcon = 'heroicon-o-sun';

    protected static string $view = 'filament.company.rochi.table-page';

    public static function canAccess(): bool
    {
        return self::isSuperadmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static fn () => Holiday::query())
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->formatStateUsing(static fn (Holiday $record) => $record->date->locale('id')->translatedFormat('l, j F Y'))->sortable(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->weight('medium')->wrap(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Tambah hari libur')->modalHeading('Tambah hari libur')->modalSubmitActionLabel('Simpan')->form(self::fields()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->modalHeading('Ubah hari libur')->modalSubmitActionLabel('Simpan')->form(self::fields()),
                Tables\Actions\DeleteAction::make()->label('Hapus')->modalHeading(static fn (Holiday $record) => "Hapus {$record->name}?"),
            ])
            ->emptyStateIcon('heroicon-o-sun')
            ->emptyStateHeading('Belum ada hari libur')
            ->emptyStateDescription('Tambahkan libur nasional dan cuti bersama yang berlaku di perusahaan.');
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Di tanggal ini tidak ada yang dihitung alpa atau terlambat. Hari kerja mingguan diatur di Pengaturan.'];
    }

    private static function fields(): array
    {
        return [
            DatePicker::make('date')
                ->label('Tanggal')
                ->required()
                ->unique(Holiday::class, 'date', ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', Filament::getTenant()->id))
                ->validationMessages(['unique' => 'Tanggal ini sudah ada di daftar.']),
            TextInput::make('name')->label('Nama')->placeholder('Misalnya Hari Raya Natal')->required()->maxLength(100),
        ];
    }
}
