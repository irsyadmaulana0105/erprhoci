<?php

namespace App\Concerns;

use App\Filament\Company\Pages\Rochi\AttendancePage;
use App\Models\Rochi\WorkPlace;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\WorkPlaceService;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Tombol absen yang sama dipakai di halaman Absen, beranda karyawan, dan halaman depan portal.
 */
trait ClocksAttendance
{
    public function clock(AttendanceService $service, WorkPlaceService $places, string $side, mixed $latitude, mixed $longitude, mixed $accuracy): void
    {
        // Halaman depan juga dibuka orang yang tidak punya akses absen.
        abort_unless(AttendancePage::canAccess(), 403);

        $place = Validator::make(compact('side', 'latitude', 'longitude', 'accuracy'), [
            'side' => ['required', 'in:in,out'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'between:0,10000000'],
        ])->validate();

        $arguments = [auth()->user(), (float) $place['latitude'], (float) $place['longitude'], (int) round($place['accuracy'])];

        try {
            $arguments[] = $places->verify(...array_slice($arguments, 1));
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Absen belum tercatat')->body($exception->getMessage())->persistent()->send();

            return;
        }

        $saved = $side === 'in' ? $service->clockIn(...$arguments) : $service->clockOut(...$arguments);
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
