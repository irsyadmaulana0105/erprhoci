<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'user_id', 'type', 'start_date', 'end_date', 'reason', 'attachment', 'status', 'decision_note', 'decided_by', 'decided_at',
    ];

    protected $casts = [
        'type' => LeaveType::class,
        'status' => LeaveStatus::class,
        'start_date' => 'date',
        'end_date' => 'date',
        'decided_at' => 'datetime',
    ];

    protected $attributes = ['status' => 'menunggu'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeTouching(Builder $query, string $from, string $until): void
    {
        $query->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from);
    }

    public function isPending(): bool
    {
        return $this->status === LeaveStatus::Pending;
    }

    public function period(): string
    {
        $format = static fn ($date) => $date->locale('id')->translatedFormat('j M Y');

        return $this->start_date->isSameDay($this->end_date) ? $format($this->start_date) : "{$format($this->start_date)} sampai {$format($this->end_date)}";
    }
}
