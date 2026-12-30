<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\ProjectStatus;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Absen dari luar kantor selama ada dinas luar yang disetujui atau masih menunggu keputusan.
 */
class FieldTripService
{
    // Di lokasi klien sinyal GPS sering lemah, tetapi titik yang lebih kasar dari ini tidak menunjukkan apa pun.
    private const MAX_ACCURACY = 1000;

    public function __construct(private readonly WorkPlaceService $places) {}

    public function between(User $user, string $from, string $until): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->whereBelongsTo($user)
            ->where('type', LeaveType::FieldTrip)
            ->where('status', '!=', LeaveStatus::Rejected)
            ->touching($from, $until)
            ->orderByRaw('status = ? desc', [LeaveStatus::Approved->value])
            ->first();
    }

    public function today(User $user): ?LeaveRequest
    {
        $today = company_today()->toDateString();

        return $this->between($user, $today, $today);
    }

    /**
     * Yang sedang dinas tetapi absen di kantor dicatat sebagai absen kantor biasa.
     *
     * @return array{place: ?string, trip: ?LeaveRequest}
     *
     * @throws ValidationException
     */
    public function locate(?LeaveRequest $trip, float $latitude, float $longitude, int $accuracy): array
    {
        try {
            $place = $this->places->verify($latitude, $longitude, $accuracy);
        } catch (ValidationException $exception) {
            if ($trip && $accuracy <= self::MAX_ACCURACY) {
                return ['place' => self::placeName($trip), 'trip' => $trip];
            }

            if (! $trip && EmployeeSetting::allows(EmployeeFeature::Leave)) {
                throw ValidationException::withMessages(['place' => $exception->getMessage() . ' Kalau sedang bertugas di luar, isi Dinas luar dulu di bawah tombol absen.']);
            }

            throw $exception;
        }

        return $place === null && $trip ? ['place' => self::placeName($trip), 'trip' => $trip] : ['place' => $place, 'trip' => null];
    }

    /**
     * Yang tidak memegang Tracking proyek hanya melihat proyek tempat ia punya tugas.
     *
     * @return Collection<int, string>
     */
    public static function projectsFor(User $user): Collection
    {
        return Project::query()
            ->whereIn('status', ProjectStatus::open())
            ->when(! in_array(PortalApp::Projects, AppAccess::appsFor($user, $user->currentCompany), true), static fn (Builder $query) => $query->whereHas('tasks', static fn (Builder $tasks) => $tasks->where('assigned_to', $user->id)))
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    private static function placeName(LeaveRequest $trip): string
    {
        return Str::limit("Dinas luar, {$trip->destination}", 95);
    }
}
