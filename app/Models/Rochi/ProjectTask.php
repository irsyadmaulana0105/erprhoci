<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectTask extends Model
{
    use Blamable;
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'project_id', 'assigned_to', 'name', 'start_date', 'end_date', 'progress', 'sort',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'progress' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $task) {
            $task->sort = $task->sort ?: (int) self::query()->where('project_id', $task->project_id)->max('sort') + 1;
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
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
