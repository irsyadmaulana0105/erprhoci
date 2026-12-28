<?php

namespace App\Models\Rochi;

use App\Models\Common\Offering;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['offering_id', 'code', 'description', 'specification', 'quantity', 'unit', 'unit_price', 'sort'];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'integer',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function amount(): int
    {
        return (int) round((float) $this->quantity * $this->unit_price);
    }
}
