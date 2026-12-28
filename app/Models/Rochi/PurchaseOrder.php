<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Concerns\HasLetterNumber;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Models\Common\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use Blamable;
    use CompanyOwned;
    use HasLetterNumber;

    protected $fillable = [
        'company_id', 'vendor_id', 'attention', 'quote_reference', 'payment_terms', 'project_id', 'number', 'date', 'expected_date', 'status', 'currency_code',
        'delivery_address', 'tax_rate', 'subtotal', 'discount_total', 'tax_total', 'total', 'notes', 'letter', 'sent_at', 'received_at',
        'created_by', 'updated_by',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $casts = [
        'letter' => 'array',
        'date' => 'date',
        'expected_date' => 'date',
        'status' => PurchaseOrderStatus::class,
        'tax_rate' => 'decimal:2',
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public static function numberPrefix(): string
    {
        return 'PO';
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort');
    }

    public function isEditable(): bool
    {
        return $this->status === PurchaseOrderStatus::Draft;
    }

    public function recalculateTotals(): void
    {
        $subtotal = $this->items()->get()->sum(static fn (PurchaseOrderItem $item) => $item->amount());
        $net = max($subtotal - (int) $this->discount_total, 0);
        $tax = (int) round($net * (float) $this->tax_rate / 100);

        $this->update([
            'subtotal' => $subtotal,
            'tax_total' => $tax,
            'total' => $net + $tax,
        ]);
    }

    public function markAsSent(): void
    {
        $this->update(['status' => PurchaseOrderStatus::Sent, 'sent_at' => now()]);
    }

    public function markAsReceived(): void
    {
        $this->update(['status' => PurchaseOrderStatus::Received, 'received_at' => now()]);
    }

    public function cancel(): void
    {
        $this->update(['status' => PurchaseOrderStatus::Cancelled]);
    }
}
