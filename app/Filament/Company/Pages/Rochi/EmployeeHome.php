<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Concerns\ClocksAttendance;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Enums\Rochi\MemberType;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\ProjectTask;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AttendanceCalendar;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttendanceTable;
use App\Services\Rochi\FieldTripService;
use App\Services\Rochi\LeaveService;
use App\Services\Rochi\TaskService;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

class EmployeeHome extends EmployeePage
{
    use ClocksAttendance;

    protected static ?string $slug = 'karyawan';

    protected static ?string $title = 'Beranda';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static string $view = 'filament.company.rochi.employee-home';

    public function journalAction(): Action
    {
        $attendance = fn () => app(AttendanceService::class)->current(auth()->user());

        return Action::make('journal')
            ->label(fn () => filled($attendance()?->activity) ? 'Ubah jurnal' : 'Isi jurnal hari ini')
            ->color('gray')
            ->size('xl')
            ->visible(fn () => $attendance()?->member_type === MemberType::Intern)
            ->modalHeading('Jurnal hari ini')
            ->modalSubmitActionLabel('Simpan jurnal')
            ->fillForm(function () use ($attendance) {
                $journal = $attendance()?->only(['activity', 'learning', 'obstacle']) ?? [];

                return [...$journal, 'activity' => ($journal['activity'] ?? null) ?: app(TaskService::class)->journalDraft(auth()->user())];
            })
            ->form(AttendanceTable::journalFields())
            ->action(function (array $data) use ($attendance) {
                $attendance()?->update($data);

                Notification::make()->success()->title('Jurnal tersimpan')->send();
            });
    }

    /**
     * Tugas mendadak: diisi hari itu juga, lalu tombol absen bisa dipakai di luar kantor sambil menunggu keputusan.
     */
    public function tripAction(): Action
    {
        return Action::make('trip')
            ->label('Dinas luar hari ini')
            ->visible(fn () => LeaveRequests::canAccess() && $this->nextClock() !== null && app(FieldTripService::class)->today(auth()->user()) === null)
            ->modalHeading('Dinas luar hari ini')
            ->modalDescription('Setelah ini Anda bisa absen dari luar kantor. Superadmin mendapat pemberitahuan untuk menyetujuinya.')
            ->modalSubmitActionLabel('Simpan dinas luar')
            ->form([
                ...LeaveRequests::tripFields(static fn () => FieldTripService::projectsFor(auth()->user()), isAlwaysTrip: true),
                Textarea::make('reason')->label('Keperluan')->placeholder('Misalnya pasang panel di line 2')->rows(2)->required()->maxLength(1000),
            ])
            ->action(static function (array $data, LeaveService $service) {
                $today = company_today()->toDateString();
                $service->submit(auth()->user(), [...$data, 'type' => LeaveType::FieldTrip, 'start_date' => $today, 'end_date' => $today]);

                Notification::make()->success()->title('Dinas luar tersimpan')->body('Sekarang tekan tombol absen.')->send();
            });
    }

    public function getHeading(): string
    {
        return '';
    }

    /**
     * Hari kerja dari Senin sampai hari ini.
     *
     * @return array<array{name: string, time: ?string, isToday: bool}>
     */
    private function week(string $timezone): array
    {
        $today = company_today();
        $start = $today->copy()->startOfWeek(CarbonInterface::MONDAY);
        $records = Attendance::query()
            ->whereBelongsTo(auth()->user())
            ->whereBetween('date', [$start->toDateString(), $today->toDateString()])
            ->get()
            ->keyBy(static fn (Attendance $record) => $record->date->toDateString());

        return array_map(static function (int $index) use ($start, $today, $records, $timezone) {
            $date = $start->copy()->addDays($index);
            $record = $records->get($date->toDateString());

            return [
                'name' => $date->locale('id')->translatedFormat('l, j M'),
                'time' => $record ? $record->in_at->timezone($timezone)->format('H:i') . ($record->out_at ? ' sampai ' . $record->out_at->timezone($timezone)->format('H:i') : ', belum absen pulang') : null,
                'isToday' => $date->isSameDay($today),
            ];
        }, range(0, (int) $start->diffInDays($today)));
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $attendance = app(AttendanceService::class)->current($user);
        $type = $attendance?->member_type ?? AttendanceService::typeOf($user);
        $settings = EmployeeSetting::current();
        $month = Attendance::query()
            ->whereBelongsTo($user)
            ->counted()
            ->whereBetween('date', [company_today()->startOfMonth()->toDateString(), company_today()->endOfMonth()->toDateString()])
            ->get();
        $minutes = (int) $month->whereNotNull('out_at')->sum(static fn (Attendance $record) => $record->in_at->diffInMinutes($record->out_at));
        $waiting = CashEntry::query()->where('requested_by', $user->id)->awaitingPayment();

        $tasks = ProjectTask::query()->where('assigned_to', $user->id)->unfinished()->get();

        return [
            'taskCount' => $tasks->count(),
            'lateTaskCount' => $tasks->filter->isLate()->count(),
            'now' => company_now(),
            'greeting' => Overview::greeting(),
            'isSuperadmin' => self::isSuperadmin(),
            'role' => self::isSuperadmin() ? 'Superadmin' : $type->getLabel(),
            'leavesToReview' => self::isSuperadmin() && LeaveApprovals::canAccess() ? LeaveRequest::query()->where('status', LeaveStatus::Pending)->count() : null,
            'day' => app(AttendanceService::class)->day($user),
            'type' => $type,
            'next' => $this->nextClock(),
            'places' => $this->clockPlaces(),
            'trip' => app(FieldTripService::class)->today($user),
            'workHours' => array_filter([$settings->inTimeFor($type), $settings->outTimeFor($type)]),
            'week' => $this->week(CompanySettingsService::getDefaultTimezone()),
            'journal' => filled($attendance?->activity) ? [
                'Uraian aktivitas' => $attendance->activity,
                'Pembelajaran yang diperoleh' => $attendance->learning,
                'Kendala yang dialami' => $attendance->obstacle,
            ] : [],
            'daysPresent' => $month->count(),
            'hours' => AttendanceCalendar::hours($minutes),
            'pendingLeaves' => LeaveRequest::query()->whereBelongsTo($user)->where('status', LeaveStatus::Pending)->count(),
            'waitingCount' => (clone $waiting)->count(),
            'waitingTotal' => Overview::money((int) $waiting->sum('amount')),
        ];
    }
}
