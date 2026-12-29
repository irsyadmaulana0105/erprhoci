<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\DayStatus;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Enums\Rochi\MemberType;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\Holiday;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Status tiap hari kerja seseorang. Dipakai kalender riwayat dan rekap bulanan, supaya angkanya selalu sama.
 */
class AttendanceCalendar
{
    /**
     * Terlambat dihitung dari jam masuk, bukan dari akhir toleransi. Null berarti tidak ada jam kerja di hari itu.
     */
    public function lateMinutes(User $user, MemberType $type, Carbon $inAt, string $date): ?int
    {
        $setting = EmployeeSetting::current();
        $start = $setting->inTimeFor($type);

        if (! $start || ! $setting->isWorkDay(Carbon::parse($date)) || Holiday::query()->whereDate('date', $date)->exists() || $this->leaves([$user->id], $date, $date)->isNotEmpty()) {
            return null;
        }

        $late = (int) floor(Carbon::parse("{$date} {$start}", company_now()->timezone)->diffInMinutes($inAt));

        return $late > $setting->tolerance ? min($late, 65535) : 0;
    }

    /**
     * Status satu bulan, dengan tanggal sebagai kunci. Hari yang belum lewat dan belum ada absennya bernilai null.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<string, array{status: ?DayStatus, record: ?Attendance, note: ?string}>>
     */
    public function month(Company $company, Collection $users, Carbon $month): array
    {
        $first = $month->copy()->startOfMonth();
        $last = $month->copy()->endOfMonth();
        [$from, $until, $today] = [$first->toDateString(), $last->toDateString(), company_today()->toDateString()];
        $ids = $users->pluck('id')->all();

        $setting = EmployeeSetting::current();
        $holidays = Holiday::query()->whereBetween('date', [$from, $until])->get()->mapWithKeys(static fn (Holiday $holiday) => [$holiday->date->toDateString() => $holiday->label()]);
        $records = Attendance::query()->whereIn('user_id', $ids)->whereBetween('date', [$from, $until])->get()->groupBy('user_id');
        $leaves = $this->leaves($ids, $from, $until)->groupBy('user_id');
        $members = Employeeship::query()->whereBelongsTo($company)->whereIn('user_id', $ids)->get()->keyBy('user_id');

        return $users->mapWithKeys(function (User $user) use ($first, $last, $today, $setting, $holidays, $records, $leaves, $members) {
            $own = $records->get($user->id, collect())->keyBy(static fn (Attendance $record) => $record->date->toDateString());
            $starts = $this->countsFrom($setting, $members->get($user->id));
            $days = [];

            for ($date = $first->copy(); $date <= $last; $date->addDay()) {
                $key = $date->toDateString();
                $record = $own->get($key);
                $leave = $leaves->get($user->id, collect())->first(static fn (LeaveRequest $leave) => $leave->start_date->toDateString() <= $key && $leave->end_date->toDateString() >= $key);
                $isOff = $holidays->has($key) || ($setting->hasSchedule() && ! $setting->isWorkDay($date));

                $days[$key] = [
                    'record' => $record,
                    'status' => match (true) {
                        $record !== null => $record->late_minutes > 0 ? DayStatus::Late : DayStatus::Present,
                        $isOff => DayStatus::Off,
                        $leave !== null => match ($leave->type) {
                            LeaveType::Sick => DayStatus::Sick,
                            LeaveType::Permit => DayStatus::Permit,
                            LeaveType::Annual => DayStatus::Annual,
                        },
                        $starts !== null && $key >= $starts && $key < $today => DayStatus::Absent,
                        default => null,
                    },
                    'note' => match (true) {
                        $record !== null => $record->lateText(),
                        $holidays->has($key) => $holidays->get($key),
                        default => null,
                    },
                ];
            }

            return [$user->id => $days];
        })->all();
    }

    /**
     * @param  array<string, array{status: ?DayStatus, record: ?Attendance, note: ?string}>  $days
     * @return array{hadir: int, terlambat: int, sakit: int, izin: int, cuti: int, alpa: int, lateMinutes: int, workMinutes: int}
     */
    public function summary(array $days): array
    {
        $days = collect($days);
        $count = static fn (DayStatus $status) => $days->where('status', $status)->count();
        $records = $days->pluck('record')->filter();

        return [
            'hadir' => $records->count(),
            'terlambat' => $count(DayStatus::Late),
            'sakit' => $count(DayStatus::Sick),
            'izin' => $count(DayStatus::Permit),
            'cuti' => $count(DayStatus::Annual),
            'alpa' => $count(DayStatus::Absent),
            'lateMinutes' => (int) $records->sum('late_minutes'),
            'workMinutes' => (int) $records->whereNotNull('out_at')->sum(static fn (Attendance $record) => $record->in_at->diffInMinutes($record->out_at)),
        ];
    }

    public static function hours(int $minutes): string
    {
        return intdiv($minutes, 60) . ' jam ' . $minutes % 60 . ' menit';
    }

    /**
     * Alpa hanya dihitung sejak jam kerja berlaku dan orangnya sudah terdaftar. Superadmin tidak wajib absen.
     */
    private function countsFrom(EmployeeSetting $setting, ?Employeeship $member): ?string
    {
        if (! $setting->hasSchedule() || ! $setting->counts_from || ! $member) {
            return null;
        }

        return max($setting->counts_from->toDateString(), $member->start_date ? Carbon::parse($member->start_date)->toDateString() : '', $member->created_at?->timezone(company_now()->timezone)->toDateString() ?? '');
    }

    /**
     * @param  array<int>  $ids
     * @return Collection<int, LeaveRequest>
     */
    private function leaves(array $ids, string $from, string $until): Collection
    {
        return LeaveRequest::query()->whereIn('user_id', $ids)->where('status', LeaveStatus::Approved)->touching($from, $until)->get();
    }
}
