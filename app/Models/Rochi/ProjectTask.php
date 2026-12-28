<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Enums\Rochi\ProjectStatus;
use App\Models\User;
use App\Services\Rochi\TaskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTask extends Model
{
    use Blamable;
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'project_id', 'assigned_to', 'name', 'start_date', 'end_date', 'progress', 'sort', 'notes', 'result', 'reported_at',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'progress' => 'integer',
        'reported_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $task) {
            $task->sort = $task->sort ?: (int) self::query()->where('project_id', $task->project_id)->max('sort') + 1;
        });

        static::created(TaskService::tellAssignee(...));
        static::updated(static fn (self $task) => $task->wasChanged('assigned_to') ? TaskService::tellAssignee($task) : null);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Tugas dari proyek yang selesai atau dibatalkan tidak ditagih lagi.
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->where('progress', '<', 100)->where(static fn (Builder $query) => $query
            ->whereNull('project_id')
            ->orWhereHas('project', static fn (Builder $query) => $query->whereIn('status', ProjectStatus::open())));
    }

    public function statusText(): string
    {
        return match (true) {
            $this->progress === 100 => 'Selesai',
            $this->isLate() => "Terlambat, baru {$this->progress}%",
            $this->progress > 0 => "Berjalan {$this->progress}%",
            default => 'Belum dimulai',
        };
    }

    /**
     * Tugas harian yang ditambah sendiri boleh dihapus sendiri.
     */
    public function isOwnNote(User $user): bool
    {
        return $this->project_id === null && $this->created_by === $user->id && $this->assigned_to === $user->id;
    }

    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }

    public function isLate(): bool
    {
        return $this->progress < 100 && $this->end_date->toDateString() < company_today()->toDateString();
    }
}
