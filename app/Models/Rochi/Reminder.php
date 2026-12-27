<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    use Blamable;
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'user_id', 'title', 'notes', 'remind_at', 'done_at', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'remind_at' => 'datetime',
        'done_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
