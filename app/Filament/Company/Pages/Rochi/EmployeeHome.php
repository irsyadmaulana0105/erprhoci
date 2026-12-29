<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Concerns\ClocksAttendance;
use App\Enums\Rochi\LeaveStatus;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\ProjectTask;
use App\Services\Rochi\AttendanceCalendar;
use App\Services\Rochi\AttendanceService;

class EmployeeHome extends EmployeePage
{
    use ClocksAttendance;

    protected static ?string $slug = 'karyawan';

    protected static ?string $title = 'Beranda';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static string $view = 'filament.company.rochi.employee-home';

    public function getHeading(): string
    {
        return '';
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $month = Attendance::query()
            ->whereBelongsTo($user)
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
            'role' => self::isSuperadmin() ? 'Superadmin' : AttendanceService::typeOf($user)->getLabel(),
            'leavesToReview' => self::isSuperadmin() && LeaveApprovals::canAccess() ? LeaveRequest::query()->where('status', LeaveStatus::Pending)->count() : null,
            'day' => app(AttendanceService::class)->day($user),
            'daysPresent' => $month->count(),
            'hours' => AttendanceCalendar::hours($minutes),
            'pendingLeaves' => LeaveRequest::query()->whereBelongsTo($user)->where('status', LeaveStatus::Pending)->count(),
            'waitingCount' => (clone $waiting)->count(),
            'waitingTotal' => Overview::money((int) $waiting->sum('amount')),
        ];
    }
}
