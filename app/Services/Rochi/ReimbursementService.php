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
            ...Arr::only($data, ['description', 'amount', 'date', 'category', 'receipt', 'notes']),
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
        abort_unless($entry->requested_by === $user->id && $entry->fresh()?->isAwaitingPayment(), 403);

        $entry->delete();

        if ($entry->receipt) {
            Storage::disk('local')->delete($entry->receipt);
        }
    }

    public function pay(CashEntry $entry): void
    {
        $entry->update(['is_paid' => true, 'date' => company_today()->toDateString()]);
        $this->tellRequester($entry, 'Reimburse sudah diganti', "{$entry->description}, " . Overview::money($entry->amount));
    }

    public function reject(CashEntry $entry, string $reason): void
    {
        $entry->update(['rejected_reason' => $reason]);
        $this->tellRequester($entry, 'Reimburse ditolak', "{$entry->description}. {$reason}");
    }

    private function tellRequester(CashEntry $entry, string $title, string $body): void
    {
        $user = $entry->requested_by ? User::find($entry->requested_by) : null;

        if ($user) {
            PortalNotifier::send($user, $entry->company, $title, $body, Reimbursements::getUrl(panel: 'company', tenant: $entry->company));
        }
    }
}
