<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\LeaveApprovals;
use App\Filament\Company\Pages\Rochi\LeaveRequests;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function submit(User $user, array $data): LeaveRequest
    {
        $type = self::type($data['type']);

        if ($this->overlaps($user, $data['start_date'], $data['end_date'], $type)) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal ini sudah ada di pengajuan Anda yang lain.']);
        }

        $leave = LeaveRequest::create([...self::details($data, $type), ...Arr::only($data, ['attachment']), 'user_id' => $user->id]);
        $company = $user->currentCompany;

        $company->allUsers()
            ->filter(static fn (User $member) => $member->id !== $user->id && self::canDecide($member, $leave))
            ->each(static fn (User $member) => PortalNotifier::send($member, $company, "{$leave->type->getLabel()} dari {$user->name}", implode('. ', array_filter([$leave->period(), $leave->tripDetail(), $leave->reason])), LeaveApprovals::getUrl(panel: 'company', tenant: $company)));

        return $leave;
    }

    /**
     * Superadmin mencatat sakit, izin, atau cuti, atau menugaskan dinas luar. Langsung disetujui.
     */
    public function record(User $owner, User $employee, array $data): LeaveRequest
    {
        $company = $owner->currentCompany;

        abort_unless($owner->ownsCompany($company) && $company->allUsers()->contains($employee), 403);

        $type = self::type($data['type']);

        if ($this->overlaps($employee, $data['start_date'], $data['end_date'], $type)) {
            throw ValidationException::withMessages(['start_date' => "{$employee->name} sudah punya pengajuan di tanggal ini."]);
        }

        $leave = LeaveRequest::create([...self::details($data, $type), 'user_id' => $employee->id]);
        $this->decide($owner, $leave, LeaveStatus::Approved, 'Dicatat oleh superadmin');

        return $leave;
    }

    /**
     * Dinas luar boleh bertemu dengan sakit atau izin, misalnya orangnya sakit di tengah dinas.
     */
    public function overlaps(User $user, string $from, string $until, LeaveType $type): bool
    {
        return LeaveRequest::query()
            ->whereBelongsTo($user)
            ->when($type === LeaveType::FieldTrip, static fn (Builder $query) => $query->where('type', LeaveType::FieldTrip), static fn (Builder $query) => $query->away())
            ->where('status', '!=', LeaveStatus::Rejected)
            ->touching($from, $until)
            ->exists();
    }

    public function cancel(User $user, LeaveRequest $leave): void
    {
        // Kalau dinasnya dihapus setelah dipakai absen, absennya lolos tanpa pernah disetujui.
        abort_unless($leave->user_id === $user->id && $leave->fresh()?->isPending() && ! $leave->attendances()->exists(), 403);

        $leave->delete();

        if ($leave->attachment) {
            Storage::disk('local')->delete($leave->attachment);
        }
    }

    public function decide(User $decider, LeaveRequest $leave, LeaveStatus $status, ?string $note = null): void
    {
        abort_unless(self::canDecide($decider, $leave), 403);

        // Keputusan boleh diganti, misalnya izin yang ternyata batal dipakai.
        $leave->update(['status' => $status, 'decision_note' => $note, 'decided_by' => $decider->id, 'decided_at' => now()]);

        PortalNotifier::send($leave->user, $leave->company, "{$leave->type->getLabel()} Anda {$status->value}", implode('. ', array_filter([$leave->period(), $leave->tripDetail(), $note])), LeaveRequests::getUrl(panel: 'company', tenant: $leave->company));
    }

    public static function type(LeaveType | string $type): LeaveType
    {
        return $type instanceof LeaveType ? $type : LeaveType::from($type);
    }

    /**
     * @return array<string, mixed>
     */
    private static function details(array $data, LeaveType $type): array
    {
        return [
            ...Arr::only($data, ['start_date', 'end_date', 'reason']),
            'type' => $type,
            ...($type === LeaveType::FieldTrip ? Arr::only($data, ['destination', 'start_time', 'project_id']) : []),
        ];
    }

    /**
     * Superadmin dan administrator, tetapi administrator tidak bisa menyetujui pengajuannya sendiri.
     */
    public static function canDecide(User $user, LeaveRequest $leave): bool
    {
        $company = $leave->company;

        return $user->ownsCompany($company)
            || ($user->id !== $leave->user_id && $user->hasCompanyRole($company, 'admin') && in_array(PortalApp::Attendance, AppAccess::appsFor($user, $company), true));
    }
}
