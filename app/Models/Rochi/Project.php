<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Concerns\HasYearlyNumber;
use App\Enums\Rochi\ProjectStatus;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use Blamable;
    use CompanyOwned;
    use HasYearlyNumber;

    protected $fillable = [
        'company_id', 'client_id', 'estimate_id', 'number', 'name', 'location', 'status', 'start_date', 'end_date',
        'notes', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'status' => 'planned',
    ];

    protected $casts = [
        'status' => ProjectStatus::class,
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public static function numberPrefix(): string
    {
        return 'PRJ';
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('sort')->orderBy('start_date');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    /**
     * Rata-rata progres tugas, ditimbang menurut lama pengerjaan.
     */
    public function progress(): int
    {
        $days = $this->tasks->sum(static fn (ProjectTask $task) => $task->durationInDays());

        if ($days === 0) {
            return $this->status === ProjectStatus::Completed ? 100 : 0;
        }

        $weighted = $this->tasks->sum(static fn (ProjectTask $task) => $task->durationInDays() * $task->progress);

        return (int) floor($weighted / $days);
    }

    public function isLate(): bool
    {
        return in_array($this->status, ProjectStatus::open(), true)
            && $this->end_date->toDateString() < company_today()->toDateString();
    }
}
