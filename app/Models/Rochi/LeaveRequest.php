<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'user_id', 'type', 'start_date', 'end_date', 'destination', 'start_time', 'project_id', 'reason', 'attachment', 'status', 'decision_note', 'decided_by', 'decided_at',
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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Absen dari luar kantor yang memakai dinas ini.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Sakit, izin, dan cuti. Orang yang dinas luar tetap bekerja dan tetap absen.
     */
    public function scopeAway(Builder $query): void
    {
        $query->where('type', '!=', LeaveType::FieldTrip);
    }

    public function scopeTouching(Builder $query, string $from, string $until): void
    {
        $query->whereDate('start_date', '<=', $until)->whereDate('end_date', '>=', $from);
    }

    public function isPending(): bool
    {
        return $this->status === LeaveStatus::Pending;
    }

    public function isTrip(): bool
    {
        return $this->type === LeaveType::FieldTrip;
    }

    public function tripDetail(): ?string
    {
        if (! $this->isTrip()) {
            return null;
        }

        return implode('. ', array_filter(["Tujuan: {$this->destination}", $this->project ? "Proyek: {$this->project->name}" : null, $this->start_time ? 'Mulai ' . substr($this->start_time, 0, 5) : null]));
    }

    public function period(): string
    {
        $format = static fn ($date) => $date->locale('id')->translatedFormat('j M Y');

        return $this->start_date->isSameDay($this->end_date) ? $format($this->start_date) : "{$format($this->start_date)} sampai {$format($this->end_date)}";
    }
}
