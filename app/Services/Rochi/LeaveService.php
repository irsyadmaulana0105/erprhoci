<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\LeaveApprovals;
use App\Filament\Company\Pages\Rochi\LeaveRequests;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function submit(User $user, array $data): LeaveRequest
    {
        if ($this->overlaps($user, $data['start_date'], $data['end_date'])) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal ini sudah ada di pengajuan Anda yang lain.']);
        }

        $leave = LeaveRequest::create([...Arr::only($data, ['type', 'start_date', 'end_date', 'reason', 'attachment']), 'user_id' => $user->id]);
        $company = $user->currentCompany;

        $company->allUsers()
            ->filter(static fn (User $member) => $member->id !== $user->id && self::canDecide($member, $leave))
            ->each(static fn (User $member) => PortalNotifier::send($member, $company, "{$leave->type->getLabel()} dari {$user->name}", "{$leave->period()}. {$leave->reason}", LeaveApprovals::getUrl(panel: 'company', tenant: $company)));

        return $leave;
    }

    /**
     * Superadmin mencatat sakit, izin, atau cuti untuk orang lain. Langsung disetujui.
     */
    public function record(User $owner, User $employee, array $data): LeaveRequest
    {
        $company = $owner->currentCompany;

        abort_unless($owner->ownsCompany($company) && $company->allUsers()->contains($employee), 403);

        if ($this->overlaps($employee, $data['start_date'], $data['end_date'])) {
            throw ValidationException::withMessages(['start_date' => "{$employee->name} sudah punya pengajuan di tanggal ini."]);
        }

        $leave = LeaveRequest::create([...Arr::only($data, ['type', 'start_date', 'end_date', 'reason']), 'user_id' => $employee->id]);
        $this->decide($owner, $leave, LeaveStatus::Approved, 'Dicatat oleh superadmin');

        return $leave;
    }

    public function overlaps(User $user, string $from, string $until): bool
    {
        return LeaveRequest::query()->whereBelongsTo($user)->where('status', '!=', LeaveStatus::Rejected)->touching($from, $until)->exists();
    }

    public function cancel(User $user, LeaveRequest $leave): void
    {
        abort_unless($leave->user_id === $user->id && $leave->fresh()?->isPending(), 403);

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

        PortalNotifier::send($leave->user, $leave->company, "{$leave->type->getLabel()} Anda {$status->value}", trim("{$leave->period()}. {$note}"), LeaveRequests::getUrl(panel: 'company', tenant: $leave->company));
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
