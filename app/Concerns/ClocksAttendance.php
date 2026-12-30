<?php

namespace App\Concerns;

use App\Models\Rochi\WorkPlace;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\FieldTripService;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Tombol absen di beranda karyawan.
 */
trait ClocksAttendance
{
    public function clock(AttendanceService $service, FieldTripService $trips, string $side, mixed $latitude, mixed $longitude, mixed $accuracy): void
    {
        // Aksesnya bisa dicabut saat halaman masih terbuka.
        abort_unless(static::canAccess(), 403);

        $place = Validator::make(compact('side', 'latitude', 'longitude', 'accuracy'), [
            'side' => ['required', 'in:in,out'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'between:0,10000000'],
        ])->validate();

        $user = auth()->user();
        $today = company_today()->toDateString();
        // Dinas yang dimulai kemarin masih berlaku untuk absen pulang shift malam.
        $trip = $trips->between($user, $side === 'out' ? $service->current($user)?->date->toDateString() ?? $today : $today, $today);
        $point = [(float) $place['latitude'], (float) $place['longitude'], (int) round($place['accuracy'])];

        try {
            ['place' => $placeName, 'trip' => $usedTrip] = $trips->locate($trip, ...$point);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Absen belum tercatat')->body($exception->getMessage())->persistent()->send();

            return;
        }

        $saved = $side === 'in' ? $service->clockIn($user, ...$point, place: $placeName, trip: $usedTrip) : $service->clockOut($user, ...$point, place: $placeName);
        $word = $side === 'in' ? 'masuk' : 'pulang';

        $saved
            ? Notification::make()->success()->title("Absen {$word} tercatat pukul " . company_now()->format('H:i'))->body($side === 'in' ? $service->day(auth()->user())['late'] : null)->send()
            : Notification::make()->warning()->title("Absen {$word} hari ini sudah tercatat sebelumnya")->send();
    }

    protected function nextClock(): ?string
    {
        $attendance = app(AttendanceService::class)->current(auth()->user());

        return match (true) {
            $attendance === null => 'in',
            $attendance->out_at === null => 'out',
            default => null,
        };
    }

    /**
     * @return Collection<int, string>
     */
    protected function clockPlaces(): Collection
    {
        return WorkPlace::query()->orderBy('name')->pluck('name');
    }
}
