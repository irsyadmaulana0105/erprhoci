<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveStatus;
use App\Models\Rochi\LeaveRequest;
use App\Services\Rochi\LeaveService;
use Filament\Forms\Components\TextInput;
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

    public function table(Table $table): Table
    {
        $decision = static fn (LeaveStatus $status, string $name, string $label) => Tables\Actions\Action::make($name)
            ->label($label)
            ->button()
            ->color($status === LeaveStatus::Approved ? 'primary' : 'gray')
            ->visible(static fn (LeaveRequest $record) => $record->status !== $status && LeaveService::canDecide(auth()->user(), $record))
            ->modalHeading(static fn (LeaveRequest $record) => "{$label} {$record->type->value} {$record->user->name}?")
            ->modalDescription(static fn (LeaveRequest $record) => "{$record->period()}. {$record->reason}")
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
            ->query(static fn () => LeaveRequest::query()->with(['user', 'decider', 'company']))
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
        return ['intro' => 'Setujui atau tolak pengajuan sakit, izin, dan cuti. Keputusan masih bisa diganti lewat Filter.'];
    }
}
