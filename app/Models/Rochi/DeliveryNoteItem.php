<?php

namespace App\Models\Rochi;

use App\Models\Common\Offering;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryNoteItem extends Model
{
    protected $fillable = ['offering_id', 'code', 'condition', 'description', 'quantity', 'unit', 'sort'];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }
}
