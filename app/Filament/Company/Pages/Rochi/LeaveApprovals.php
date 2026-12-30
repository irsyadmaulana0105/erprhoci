<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use App\Services\Rochi\FieldTripService;
use App\Services\Rochi\LeaveService;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class LeaveApprovals extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/persetujuan-izin';

    protected static ?string $title = 'Persetujuan izin';

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static string $view = 'filament.company.rochi.table-page';

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::Leave;
    }

    public static function canAccess(): bool
    {
        return EmployeeAttendance::canAccess() && self::isTurnedOn();
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) (LeaveRequest::query()->where('status', LeaveStatus::Pending)->count() ?: '') ?: null;
    }

    protected function getHeaderActions(): array
    {
        $employees = static fn () => Filament::getTenant()->allUsers()->sortBy('name');

        return [
            Action::make('record')
                ->label('Catat izin atau dinas')
                ->visible(static fn () => self::isSuperadmin())
                ->modalHeading('Catat izin atau dinas luar')
                ->modalDescription('Langsung disetujui, tampil di kalender orangnya, dan orangnya mendapat notifikasi.')
                ->modalSubmitActionLabel('Simpan')
                ->form([
                    Select::make('user_id')->label('Karyawan')->options(static fn () => $employees()->pluck('name', 'id'))->searchable()->required(),
                    Radio::make('type')->label('Jenis')->options(LeaveType::class)->default(LeaveType::Annual->value)->inline()->inlineLabel(false)->live()->required(),
                    DatePicker::make('start_date')
                        ->label('Dari tanggal')
                        ->live()
                        ->afterStateUpdated(static fn (?string $state, Get $get, callable $set) => $state && $get('end_date') < $state ? $set('end_date', $state) : null)
                        ->required()
                        ->rule(static fn (Get $get) => static function (string $attribute, mixed $value, Closure $fail) use ($get, $employees) {
                            $employee = $employees()->firstWhere('id', (int) $get('user_id'));

                            if ($employee && $get('end_date') && $get('type') && app(LeaveService::class)->overlaps($employee, $value, $get('end_date'), LeaveService::type($get('type')))) {
                                $fail("{$employee->name} sudah punya pengajuan di tanggal ini.");
                            }
                        }),
                    DatePicker::make('end_date')
                        ->label('Sampai tanggal')
                        ->afterOrEqual('start_date')
                        ->validationMessages(['after_or_equal' => 'Tidak boleh sebelum tanggal mulai.'])
                        ->required(),
                    ...LeaveRequests::tripFields(static fn () => FieldTripService::projectsFor(auth()->user())),
                    TextInput::make('reason')->label('Keterangan')->placeholder('Misalnya cuti tahunan atau pasang panel')->required()->maxLength(300),
                ])
                ->action(static function (array $data, LeaveService $service) {
                    $employee = User::query()->findOrFail($data['user_id']);
                    $service->record(auth()->user(), $employee, $data);

                    Notification::make()->success()->title(LeaveService::type($data['type'])->getLabel() . " {$employee->name} tercatat")->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $decision = static fn (LeaveStatus $status, string $name, string $label) => Tables\Actions\Action::make($name)
            ->label($label)
            ->button()
            ->color($status === LeaveStatus::Approved ? 'primary' : 'gray')
            ->visible(static fn (LeaveRequest $record) => $record->status !== $status && LeaveService::canDecide(auth()->user(), $record))
            ->modalHeading(static fn (LeaveRequest $record) => "{$label} " . lcfirst($record->type->getLabel()) . " {$record->user->name}?")
            ->modalDescription(static fn (LeaveRequest $record) => implode('. ', array_filter([$record->period(), $record->tripDetail(), $record->reason])))
            ->modalSubmitActionLabel($label)
            ->form([
                TextInput::make('note')
                    ->label($status === LeaveStatus::Rejected ? 'Alasan' : 'Catatan')
                    ->helperText('Terlihat oleh yang mengajukan.' . ($status === LeaveStatus::Rejected ? '' : ' Boleh dikosongkan.'))
                    ->required($status === LeaveStatus::Rejected)
                    ->maxLength(300),
            ])
            ->action(static function (LeaveRequest $record, array $data, LeaveService $service) use ($status) {
                $service->decide(auth()->user(), $record, $status, $data['note'] ?? null);

                Notification::make()->success()->title("Pengajuan {$status->value}")->send();
            });

        return $table
            ->query(static fn () => LeaveRequest::query()->with(['user', 'decider', 'company', 'project']))
            ->defaultSort('start_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->label('Nama')->searchable()->weight('medium'),
                ...LeaveRequests::columns(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Status')->options(LeaveStatus::class)->default(LeaveStatus::Pending->value),
            ])
            ->actions([
                $decision(LeaveStatus::Approved, 'approve', 'Setujui'),
                $decision(LeaveStatus::Rejected, 'reject', 'Tolak'),
            ])
            ->emptyStateIcon('heroicon-o-check-badge')
            ->emptyStateHeading('Tidak ada pengajuan dengan status ini')
            ->emptyStateDescription('Ubah Status di Filter untuk melihat yang sudah diputuskan.');
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Setujui atau tolak pengajuan sakit, izin, cuti, dan dinas luar. Dinas luar yang ditolak membuat absennya di luar kantor tidak dihitung hadir. Keputusan masih bisa diganti lewat Filter.'];
    }
}
