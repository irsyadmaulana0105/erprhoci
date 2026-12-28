<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveType;
use App\Models\Rochi\LeaveRequest;
use App\Services\Rochi\LeaveService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class LeaveRequests extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/izin';

    protected static ?string $title = 'Sakit, izin, dan cuti';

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
                ->modalHeading('Ajukan sakit, izin, atau cuti')
                ->modalSubmitActionLabel('Kirim pengajuan')
                ->form([
                    Radio::make('type')->label('Jenis')->options(LeaveType::class)->default(LeaveType::Permit->value)->inline()->inlineLabel(false)->required(),
                    DatePicker::make('start_date')
                        ->label('Dari tanggal')
                        ->default(static fn () => company_today()->toDateString())
                        ->minDate(static fn () => company_today()->subDays(31)->toDateString())
                        ->maxDate(static fn () => company_today()->addYear()->toDateString())
                        ->live()
                        ->afterStateUpdated(static fn (?string $state, Get $get, callable $set) => $state && $get('end_date') < $state ? $set('end_date', $state) : null)
                        ->required()
                        ->rule(static fn (Get $get) => static function (string $attribute, mixed $value, Closure $fail) use ($get) {
                            if ($get('end_date') && app(LeaveService::class)->overlaps(auth()->user(), $value, $get('end_date'))) {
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
                    Textarea::make('reason')->label('Keterangan')->rows(3)->required()->maxLength(1000),
                    FileUpload::make('attachment')
                        ->label('Surat dokter atau bukti lain')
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
            ->query(static fn () => LeaveRequest::query()->with('decider')->where('user_id', auth()->id()))
            ->defaultSort('start_date', 'desc')
            ->columns(self::columns())
            ->actions([
                Tables\Actions\Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->visible(static fn (LeaveRequest $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan pengajuan ini?')
                    ->modalDescription(static fn (LeaveRequest $record) => "{$record->type->getLabel()}, {$record->period()}")
                    ->modalSubmitActionLabel('Batalkan pengajuan')
                    ->action(static fn (LeaveRequest $record, LeaveService $service) => $service->cancel(auth()->user(), $record)),
            ])
            ->emptyStateIcon('heroicon-o-calendar')
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Tekan Ajukan kalau Anda sakit, perlu izin, atau ingin cuti.');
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
            Tables\Columns\TextColumn::make('reason')->label('Keterangan')->wrap(),
            Tables\Columns\TextColumn::make('attachment')
                ->label('Bukti')
                ->formatStateUsing(static fn () => 'Lihat')
                ->color('primary')
                ->url(static fn (LeaveRequest $record) => $record->attachment ? Storage::disk('local')->temporaryUrl($record->attachment, now()->addMinutes(30)) : null, shouldOpenInNewTab: true),
        ];
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Hari yang disetujui muncul di kalender riwayat absen dan tidak dihitung alpa.'];
    }
}
