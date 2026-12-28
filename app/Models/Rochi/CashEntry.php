<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Enums\Rochi\CashType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashEntry extends Model
{
    use Blamable;
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'project_id', 'purchase_order_id', 'type', 'date', 'description', 'category', 'paid_to', 'amount',
        'is_paid', 'receipt', 'notes', 'requested_by', 'rejected_reason', 'requested_amount', 'bank_account', 'approved_at', 'approved_by', 'transfer_proof', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'type' => CashType::class,
        'date' => 'date',
        'amount' => 'integer',
        'is_paid' => 'boolean',
        'requested_amount' => 'integer',
        'approved_at' => 'datetime',
    ];

    protected $attributes = [
        'is_paid' => true,
    ];

    protected static function booted(): void
    {
        // Jenisnya bisa diganti setelah isian lain diisi, jadi isian yang tidak berlaku lagi dibersihkan.
        static::saving(static function (self $entry) {
            if ($entry->type !== CashType::Reimbursement) {
                $entry->is_paid = true;
            }

            if ($entry->is_paid) {
                $entry->rejected_reason = null;
            }

            if (! $entry->type->canComeFromOrder()) {
                $entry->purchase_order_id = null;
            }
        });
    }

    /**
     * Uang masuk positif, uang keluar negatif.
     */
    public function signedAmount(): int
    {
        return $this->type === CashType::Income ? $this->amount : -$this->amount;
    }

    /**
     * Reimburse yang masih harus diganti. Yang ditolak tidak dihitung.
     */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where('is_paid', false)->whereNull('rejected_reason');
    }

    public function isAwaitingPayment(): bool
    {
        return ! $this->is_paid && $this->rejected_reason === null;
    }

    /**
     * Hanya pengajuan dari karyawan yang perlu disetujui. Reimburse yang dicatat pengelola kas langsung bisa dibayar.
     */
    public function needsApproval(): bool
    {
        return $this->isAwaitingPayment() && $this->requested_by !== null && $this->approved_at === null;
    }

    public function receiptNumber(): string
    {
        return 'KWT-' . $this->date->year . '-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function paymentStatus(): string
    {
        return match (true) {
            $this->is_paid => 'Sudah diganti',
            $this->rejected_reason !== null => 'Ditolak',
            $this->needsApproval() => 'Menunggu persetujuan',
            $this->approved_at !== null => 'Disetujui, menunggu dibayar',
            default => 'Menunggu diganti',
        };
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
