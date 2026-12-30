<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\CashType;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Reimbursements;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Models\Rochi\CashEntry;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Pengajuan karyawan langsung menjadi catatan reimburse di Opex & capex, jadi tidak perlu disalin.
 */
class ReimbursementService
{
    public function submit(User $user, array $data): CashEntry
    {
        $entry = CashEntry::create([
            ...Arr::only($data, ['description', 'amount', 'date', 'category', 'receipt', 'notes', 'bank_account']),
            'requested_amount' => $data['amount'],
            'type' => CashType::Reimbursement,
            'paid_to' => $user->name,
            'requested_by' => $user->id,
            'is_paid' => false,
        ]);

        $company = $user->currentCompany;

        $company->allUsers()
            ->filter(static fn (User $member) => $member->id !== $user->id && in_array(PortalApp::Cash, AppAccess::appsFor($member, $company), true))
            ->each(static fn (User $member) => PortalNotifier::send($member, $company, "Reimburse dari {$user->name}", "{$entry->description}, " . Overview::money($entry->amount), CashEntryResource::getUrl(panel: 'company', tenant: $company)));

        return $entry;
    }

    public function cancel(User $user, CashEntry $entry): void
    {
        abort_unless($entry->requested_by === $user->id && $entry->fresh()?->needsApproval(), 403);

        $entry->delete();

        if ($entry->receipt) {
            Storage::disk('local')->delete($entry->receipt);
        }
    }

    public function approve(User $user, CashEntry $entry, int $amount): void
    {
        abort_unless(self::canDecide($user, $entry), 403);
        abort_unless($entry->fresh()?->needsApproval() && $amount > 0 && $amount <= $entry->amount, 422);

        $entry->update(['amount' => $amount, 'approved_at' => now(), 'approved_by' => $user->id]);
        $this->tellRequester($entry, 'Reimburse disetujui', "{$entry->description}, " . Overview::money($amount) . '. Menunggu dibayar.');
    }

    public function pay(User $user, CashEntry $entry, ?string $proof = null): void
    {
        abort_unless(self::canDecide($user, $entry), 403);
        $current = $entry->fresh();
        abort_unless($current?->isAwaitingPayment() && ! $current->needsApproval(), 422);

        $entry->update(['is_paid' => true, 'transfer_proof' => $proof, 'date' => company_today()->toDateString()]);
        $this->tellRequester($entry, 'Reimburse sudah diganti', "{$entry->description}, " . Overview::money($entry->amount));
    }

    public function reject(User $user, CashEntry $entry, string $reason): void
    {
        abort_unless(self::canDecide($user, $entry), 403);
        abort_unless($entry->fresh()?->isAwaitingPayment(), 422);

        $entry->update(['rejected_reason' => $reason]);
        $this->tellRequester($entry, 'Reimburse ditolak', "{$entry->description}. {$reason}");
    }

    /**
     * Pengelola kas tidak bisa memutuskan atau membayar pengajuannya sendiri. Superadmin boleh.
     */
    public static function canDecide(User $user, CashEntry $entry): bool
    {
        return $entry->requested_by !== $user->id || $user->ownsCompany($entry->company);
    }

    private function tellRequester(CashEntry $entry, string $title, string $body): void
    {
        $user = $entry->requested_by ? User::find($entry->requested_by) : null;

        if ($user) {
            PortalNotifier::send($user, $entry->company, $title, $body, Reimbursements::getUrl(panel: 'company', tenant: $entry->company));
        }
    }
}
