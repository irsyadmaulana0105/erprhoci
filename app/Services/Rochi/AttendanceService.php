<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\MemberType;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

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
     * @return array{in: ?string, out: ?string, from: ?float, until: ?float, late: ?string, journalMissing: bool}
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
            'journalMissing' => $record?->member_type === MemberType::Intern && blank($record->activity),
        ];
    }

    public function clockIn(User $user, float $latitude, float $longitude, int $accuracy, ?string $place = null): bool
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
                'late_minutes' => app(AttendanceCalendar::class)->lateMinutes($user, $type, $now, $date),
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
