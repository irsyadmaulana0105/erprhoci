<?php

namespace App\Policies;

use App\Enums\Rochi\PurchaseOrderStatus;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RochiRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $record): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $record): bool
    {
        if ($record instanceof PurchaseOrder || $record instanceof DeliveryNote) {
            return $record->isEditable();
        }

        return true;
    }

    public function delete(User $user, Model $record): bool
    {
        if (! $this->mayDelete($user)) {
            return false;
        }

        // Dokumen yang sudah keluar tetap disimpan sebagai arsip.
        if ($record instanceof PurchaseOrder) {
            return $record->isEditable() || $record->status === PurchaseOrderStatus::Cancelled;
        }

        // Pengajuan karyawan adalah bukti siapa meminta dan siapa menyetujui.
        if ($record instanceof CashEntry && $record->requested_by !== null) {
            return $user->ownsCompany($record->company);
        }

        return ! $record instanceof DeliveryNote || $record->isEditable();
    }

    public function deleteAny(User $user): bool
    {
        return $this->mayDelete($user);
    }

    private function mayDelete(User $user): bool
    {
        return $user->hasCompanyPermission($user->currentCompany, 'delete');
    }
}
