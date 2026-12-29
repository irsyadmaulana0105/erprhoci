<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\HolidayType;
use App\Models\Rochi\Holiday;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
            ->defaultSort('date')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->formatStateUsing(static fn (Holiday $record) => $record->date->locale('id')->translatedFormat('l, j F Y'))->sortable()->wrap(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->description(static fn (Holiday $record) => $record->type->getLabel())->weight('medium')->wrap(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('year')
                    ->label('Tahun')
                    ->options(static fn () => self::years())
                    ->default(static fn () => (Holiday::query()->whereDate('date', '>=', company_today()->toDateString())->orderBy('date')->first()?->date ?? company_today())->year)
                    ->selectablePlaceholder(false)
                    ->query(static fn (Builder $query, array $data) => $query->when($data['value'] ?? null, static fn (Builder $query, $year) => $query->whereYear('date', $year))),
            ], layout: FiltersLayout::AboveContent)
            ->headerActions([
                $this->officialAction(),
                Tables\Actions\CreateAction::make()->label('Tambah hari libur')->modalHeading('Tambah hari libur')->modalSubmitActionLabel('Simpan')->form(self::fields()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Ubah')->icon(null)->modalHeading('Ubah hari libur')->modalSubmitActionLabel('Simpan')->form(self::fields()),
                Tables\Actions\DeleteAction::make()->label('Hapus')->icon(null)->modalHeading(static fn (Holiday $record) => "Hapus {$record->name}?"),
            ])
            ->emptyStateIcon('heroicon-o-sun')
            ->emptyStateHeading('Belum ada hari libur di tahun ini')
            ->emptyStateDescription('Tekan Isi dari kalender resmi, atau tambahkan sendiri satu per satu.');
    }

    /**
     * Hanya menambah tanggal yang belum ada. Isian yang sudah diubah superadmin tidak ditimpa.
     */
    private function officialAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('official')
            ->label('Isi dari kalender resmi')
            ->color('gray')
            ->modalHeading('Isi dari kalender resmi')
            ->modalDescription('Sumbernya Keputusan Bersama tiga menteri. Hanya tanggal yang belum ada di daftar yang ditampilkan.')
            ->modalSubmitActionLabel('Tambahkan yang dicentang')
            ->fillForm(static fn () => self::missingDates(self::firstIncompleteYear()))
            ->form([
                Select::make('year')
                    ->label('Tahun')
                    ->options(array_combine(array_keys(Holiday::official()), array_keys(Holiday::official())))
                    ->selectablePlaceholder(false)
                    ->live()
                    ->afterStateUpdated(static fn (mixed $state, Set $set) => array_map($set, array_keys(self::missingDates((int) $state)), self::missingDates((int) $state)))
                    ->required(),
                self::datesField(HolidayType::National),
                self::datesField(HolidayType::Joint)->helperText('Untuk perusahaan swasta, cuti bersama mengikuti keputusan pimpinan. Hapus centang di tanggal yang tetap masuk kerja.'),
                Placeholder::make('complete')
                    ->hiddenLabel()
                    ->content('Semua tanggal resmi tahun ini sudah ada di daftar.')
                    ->visible(static fn (Get $get) => ! array_filter(array_diff_key(self::missingDates((int) $get('year')), ['year' => 0]))),
            ])
            ->action(function (array $data) {
                $official = Holiday::official()[(int) $data['year']];
                $added = 0;

                foreach ([HolidayType::National, HolidayType::Joint] as $type) {
                    foreach (array_intersect_key($official[$type->value], array_flip($data[$type->value] ?? [])) as $date => $name) {
                        $added += (int) Holiday::query()->firstOrCreate(['date' => $date], ['type' => $type, 'name' => $name])->wasRecentlyCreated;
                    }
                }

                $this->tableFilters['year']['value'] = (int) $data['year'];
                $this->updatedTableFilters();

                Notification::make()->status($added ? 'success' : 'info')->title($added ? "{$added} tanggal ditambahkan" : 'Tidak ada tanggal yang ditambahkan')->send();
            });
    }

    private static function datesField(HolidayType $type): CheckboxList
    {
        return CheckboxList::make($type->value)
            ->label($type->getLabel())
            ->options(static fn (Get $get) => collect(self::missingDates((int) $get('year'))[$type->value])
                ->mapWithKeys(static fn (string $date) => [$date => Carbon::parse($date)->locale('id')->translatedFormat('l, j F') . ': ' . Holiday::official()[(int) $get('year')][$type->value][$date]])
                ->all())
            ->bulkToggleable()
            ->visible(static fn (Get $get) => (bool) self::missingDates((int) $get('year'))[$type->value]);
    }

    /**
     * @return array<string, int|list<string>>
     */
    private static function missingDates(int $year): array
    {
        $known = Holiday::query()->whereYear('date', $year)->get()->map(static fn (Holiday $holiday) => $holiday->date->toDateString())->all();
        $official = Holiday::official()[$year] ?? [];

        return [
            'year' => $year,
            ...array_map(static fn (HolidayType $type) => array_values(array_diff(array_keys($official[$type->value] ?? []), $known)), [
                HolidayType::National->value => HolidayType::National,
                HolidayType::Joint->value => HolidayType::Joint,
            ]),
        ];
    }

    private static function firstIncompleteYear(): int
    {
        $years = array_values(array_filter(array_keys(Holiday::official()), static fn (int $year) => $year >= company_today()->year));

        // Di akhir tahun, yang perlu disiapkan adalah kalender tahun depan.
        return collect($years)->first(static fn (int $year) => collect(Holiday::official()[$year])->collapse()->keys()->contains(static fn (string $date) => $date >= company_today()->toDateString()))
            ?? array_key_last(Holiday::official());
    }

    /**
     * @return array<int, int>
     */
    private static function years(): array
    {
        $years = Holiday::query()->pluck('date')->map(static fn (Carbon $date) => $date->year)->merge(array_keys(Holiday::official()))->push(company_today()->year)->unique()->sort();

        return $years->combine($years)->all();
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Tanggal di sini tampil merah di kalender semua karyawan, dan tidak ada yang dihitung alpa atau terlambat. Hari kerja mingguan diatur di Pengaturan.'];
    }

    private static function fields(): array
    {
        return [
            DatePicker::make('date')
                ->label('Tanggal')
                ->required()
                ->unique(Holiday::class, 'date', ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', Filament::getTenant()->id))
                ->validationMessages(['unique' => 'Tanggal ini sudah ada di daftar.']),
            Radio::make('type')->label('Jenis')->options(HolidayType::class)->default(HolidayType::Company->value)->required(),
            TextInput::make('name')->label('Nama')->placeholder('Misalnya Hari Raya Natal')->required()->maxLength(100),
        ];
    }
}
