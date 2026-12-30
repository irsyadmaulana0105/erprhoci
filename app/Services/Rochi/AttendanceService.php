<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\MemberType;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Jam selalu diambil dari server, bukan dari HP, supaya tidak bisa dimundurkan.
 */
class AttendanceService
{
    // Shift malam absen pulang di hari berikutnya, jadi absen yang masih terbuka tetap berlaku selama ini.
    private const OPEN_HOURS = 18;

    public function current(User $user): ?Attendance
    {
        $records = Attendance::query()->whereBelongsTo($user);

        return (clone $records)->whereNull('out_at')->where('in_at', '>=', now()->subHours(self::OPEN_HOURS))->latest('in_at')->first()
            ?? $records->whereDate('date', company_today()->toDateString())->first();
    }

    public static function typeOf(User $user): MemberType
    {
        return Employeeship::query()
            ->where('company_id', $user->current_company_id)
            ->whereBelongsTo($user)
            ->first()?->member_type ?? MemberType::Employee;
    }

    /**
     * @return array{in: ?string, out: ?string, from: ?float, until: ?float, late: ?string, isYesterday: bool}
     */
    public function day(User $user): array
    {
        $now = company_now();
        $record = $this->current($user);
        $in = $record?->in_at->timezone($now->timezone);
        $out = $record?->out_at?->timezone($now->timezone);
        // Letak di garis 24 jam. Shift malam yang mulai kemarin digambar dari tepi kiri.
        $position = static fn ($time) => round(max(0, min(100, $now->copy()->startOfDay()->diffInMinutes($time) / 14.4)), 2);

        return [
            'in' => $in?->format('H:i'),
            'out' => $out?->format('H:i'),
            'from' => $in ? $position($in) : null,
            'until' => $out ? $position($out) : null,
            'late' => $record?->lateText(),
            'isYesterday' => $in !== null && $in->lt($now->copy()->startOfDay()),
        ];
    }

    public function clockIn(User $user, float $latitude, float $longitude, int $accuracy, ?string $place = null, ?LeaveRequest $trip = null): bool
    {
        if ($this->current($user)) {
            return false;
        }

        $type = self::typeOf($user);
        $date = company_today()->toDateString();
        $now = now();

        try {
            Attendance::create([
                'user_id' => $user->id,
                'member_type' => $type,
                'date' => $date,
                'late_minutes' => app(AttendanceCalendar::class)->lateMinutes($user, $type, $now, $date, $trip?->start_time),
                'leave_request_id' => $trip?->id,
                'in_at' => $now,
                'in_latitude' => $latitude,
                'in_longitude' => $longitude,
                'in_accuracy' => $accuracy,
                'in_place' => $place,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * Absen untuk orang yang lupa atau tidak bisa absen masuk. Lokasinya kosong, dan alasannya terlihat oleh orangnya.
     */
    public function record(User $owner, User $employee, MemberType $type, Carbon $inAt, ?Carbon $outAt, string $reason): Attendance
    {
        $company = $owner->currentCompany;

        abort_unless($owner->ownsCompany($company) && Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($employee)->exists(), 403);

        $date = $inAt->copy()->timezone(company_now()->timezone)->toDateString();
        $trip = app(FieldTripService::class)->between($employee, $date, $date);
        $trip = $trip?->isPending() ? null : $trip;

        try {
            return Attendance::create([
                'user_id' => $employee->id,
                'member_type' => $type,
                'date' => $date,
                'late_minutes' => app(AttendanceCalendar::class)->lateMinutes($employee, $type, $inAt, $date, $trip?->start_time),
                'leave_request_id' => $trip?->id,
                'in_at' => $inAt,
                'out_at' => $outAt,
                'correction' => self::correctionNote('Ditambahkan', $owner, $reason),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['in_at' => "{$employee->name} sudah punya absen di tanggal ini. Pakai Koreksi jam di tabel."]);
        }
    }

    public static function correctionNote(string $what, User $by, string $reason): string
    {
        return "{$what} {$by->name}, " . company_today()->format('d/m/Y') . ": {$reason}";
    }

    public function clockOut(User $user, float $latitude, float $longitude, int $accuracy, ?string $place = null): bool
    {
        $attendance = $this->current($user);

        return $attendance !== null && Attendance::query()->whereKey($attendance->id)->whereNull('out_at')->update([
            'out_at' => now(),
            'out_latitude' => $latitude,
            'out_longitude' => $longitude,
            'out_accuracy' => $accuracy,
            'out_place' => $place,
        ]) === 1;
    }
}
