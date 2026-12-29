<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\DayStatus;
use App\Enums\Rochi\PortalApp;
use App\Models\Company;
use App\Models\Employeeship;

/**
 * Kehadiran tim tujuh hari terakhir, untuk grafik di dashboard superadmin.
 */
class TeamAttendance
{
    public const DAYS = 7;

    public function __construct(private readonly AttendanceCalendar $calendar) {}

    /**
     * @return array{total: int, present: int, days: list<array{name: string, date: string, isOff: bool, hadir: int, terlambat: int, izin: int, alpa: int, belum: int}>}
     */
    public function week(Company $company): array
    {
        $users = Employeeship::query()
            ->with('user')
            ->whereBelongsTo($company)
            ->whereJsonContains('apps', PortalApp::Attendance->value)
            ->get()
            ->pluck('user')
            ->filter();

        $today = company_today();
        $first = $today->copy()->subDays(self::DAYS - 1);
        $months = [];

        foreach ([$first, $today] as $date) {
            $months[$date->format('Y-m')] ??= $this->calendar->month($company, $users, $date);
        }

        $days = array_map(static function (int $index) use ($first, $months, $users) {
            $date = $first->copy()->addDays($index);
            $statuses = $users->map(static fn ($user) => $months[$date->format('Y-m')][$user->id][$date->toDateString()]['status']);
            $count = static fn (?DayStatus ...$wanted) => $statuses->filter(static fn (?DayStatus $status) => in_array($status, $wanted, true))->count();

            return [
                'name' => $date->locale('id')->translatedFormat('D'),
                'date' => $date->locale('id')->translatedFormat('l, j F'),
                'isOff' => $statuses->isNotEmpty() && $count(DayStatus::Off) === $statuses->count(),
                'hadir' => $count(DayStatus::Present),
                'terlambat' => $count(DayStatus::Late),
                'izin' => $count(DayStatus::Sick, DayStatus::Permit, DayStatus::Annual),
                'alpa' => $count(DayStatus::Absent),
                'belum' => $count(null),
            ];
        }, range(0, self::DAYS - 1));

        $last = $days[self::DAYS - 1];

        return ['total' => $users->count(), 'present' => $last['hadir'] + $last['terlambat'], 'days' => $days];
    }
}
