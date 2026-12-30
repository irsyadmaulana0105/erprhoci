<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveType;
use App\Models\Rochi\LeaveRequest;
use App\Services\Rochi\FieldTripService;
use App\Services\Rochi\LeaveService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class LeaveRequests extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/izin';

    protected static ?string $title = 'Izin dan dinas luar';

    protected static ?string $navigationIcon = 'heroicon-o-calendar';

    protected static string $view = 'filament.company.rochi.table-page';

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::Leave;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')
                ->label('Ajukan')
                ->modalHeading('Ajukan izin atau dinas luar')
                ->modalSubmitActionLabel('Kirim pengajuan')
                ->form([
                    Radio::make('type')->label('Jenis')->options(LeaveType::class)->default(LeaveType::Permit->value)->inline()->inlineLabel(false)->live()->required(),
                    DatePicker::make('start_date')
                        ->label('Dari tanggal')
                        ->default(static fn () => company_today()->toDateString())
                        ->minDate(static fn (Get $get) => (self::isTrip($get) ? company_today() : company_today()->subDays(31))->toDateString())
                        ->maxDate(static fn () => company_today()->addYear()->toDateString())
                        ->live()
                        ->afterStateUpdated(static fn (?string $state, Get $get, callable $set) => $state && $get('end_date') < $state ? $set('end_date', $state) : null)
                        ->required()
                        ->rule(static fn (Get $get) => static function (string $attribute, mixed $value, Closure $fail) use ($get) {
                            if ($get('end_date') && $get('type') && app(LeaveService::class)->overlaps(auth()->user(), $value, $get('end_date'), LeaveService::type($get('type')))) {
                                $fail('Tanggal ini sudah ada di pengajuan Anda yang lain.');
                            }
                        }),
                    DatePicker::make('end_date')
                        ->label('Sampai tanggal')
                        ->default(static fn () => company_today()->toDateString())
                        ->afterOrEqual('start_date')
                        ->maxDate(static fn () => company_today()->addYear()->toDateString())
                        ->validationMessages(['after_or_equal' => 'Tidak boleh sebelum tanggal mulai.'])
                        ->required(),
                    ...self::tripFields(static fn () => FieldTripService::projectsFor(auth()->user())),
                    Textarea::make('reason')->label(static fn (Get $get) => self::isTrip($get) ? 'Keperluan' : 'Keterangan')->rows(3)->required()->maxLength(1000),
                    FileUpload::make('attachment')
                        ->label(static fn (Get $get) => self::isTrip($get) ? 'Surat tugas atau bukti lain' : 'Surat dokter atau bukti lain')
                        ->helperText('Opsional. Foto atau PDF, maksimal 10 MB.')
                        ->disk('local')
                        ->directory('izin')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(10240),
                ])
                ->action(static function (array $data, LeaveService $service) {
                    $service->submit(auth()->user(), $data);

                    Notification::make()->success()->title('Pengajuan terkirim')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static fn () => LeaveRequest::query()->with(['decider', 'project'])->withExists('attendances')->where('user_id', auth()->id()))
            ->defaultSort('start_date', 'desc')
            ->columns(self::columns())
            ->actions([
                Tables\Actions\Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->visible(static fn (LeaveRequest $record) => $record->isPending() && ! $record->attendances_exists)
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan pengajuan ini?')
                    ->modalDescription(static fn (LeaveRequest $record) => "{$record->type->getLabel()}, {$record->period()}")
                    ->modalSubmitActionLabel('Batalkan pengajuan')
                    ->action(static fn (LeaveRequest $record, LeaveService $service) => $service->cancel(auth()->user(), $record)),
            ])
            ->emptyStateIcon('heroicon-o-calendar')
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Tekan Ajukan kalau Anda sakit, perlu izin, ingin cuti, atau bertugas di luar kantor.');
    }

    /**
     * Isian yang hanya ada untuk dinas luar.
     *
     * @param  Closure(): Collection<int, string>  $projects
     * @return array<Field>
     */
    public static function tripFields(Closure $projects, bool $isAlwaysTrip = false): array
    {
        $isTrip = static fn (Get $get) => $isAlwaysTrip || self::isTrip($get);

        return [
            TextInput::make('destination')->label('Tujuan')->placeholder('Nama tempat dan kotanya')->visible($isTrip)->required()->maxLength(150),
            Select::make('project_id')
                ->label('Untuk proyek')
                ->options($projects)
                ->in(static fn () => $projects()->keys()->all())
                ->searchable()
                ->visible(static fn (Get $get) => $isTrip($get) && $projects()->isNotEmpty()),
            TimePicker::make('start_time')
                ->label('Mulai jam')
                ->seconds(false)
                ->helperText('Isi hanya kalau mulainya bukan di jam masuk kantor. Terlambat dihitung dari jam ini.')
                ->visible($isTrip),
        ];
    }

    private static function isTrip(Get $get): bool
    {
        return filled($get('type')) && LeaveService::type($get('type')) === LeaveType::FieldTrip;
    }

    /**
     * @return array<Tables\Columns\TextColumn>
     */
    public static function columns(): array
    {
        return [
            Tables\Columns\TextColumn::make('type')->label('Jenis')->weight('medium'),
            Tables\Columns\TextColumn::make('start_date')->label('Tanggal')->formatStateUsing(static fn (LeaveRequest $record) => $record->period())->sortable()->wrap(),
            Tables\Columns\TextColumn::make('status')
                ->label('Status')
                ->color(static fn (LeaveRequest $record) => $record->status->getColor())
                ->description(static fn (LeaveRequest $record) => implode('. ', array_filter([$record->decider ? "Oleh {$record->decider->name}" : null, $record->decision_note])) ?: null)
                ->wrap(),
            Tables\Columns\TextColumn::make('reason')->label('Keterangan')->description(static fn (LeaveRequest $record) => $record->tripDetail())->wrap(),
            Tables\Columns\TextColumn::make('attachment')
                ->label('Bukti')
                ->formatStateUsing(static fn () => 'Lihat')
                ->color('primary')
                ->url(static fn (LeaveRequest $record) => $record->attachment ? Storage::disk('local')->temporaryUrl($record->attachment, now()->addMinutes(30)) : null, shouldOpenInNewTab: true),
        ];
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Hari sakit, izin, dan cuti yang disetujui tidak dihitung alpa. Saat dinas luar Anda tetap absen, dan tombolnya bisa dipakai dari luar kantor.'];
    }
}
