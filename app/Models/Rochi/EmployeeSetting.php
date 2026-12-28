<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\MemberType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class EmployeeSetting extends Model
{
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'in_time', 'out_time', 'intern_in_time', 'intern_out_time', 'tolerance', 'work_days', 'counts_from',
        'disabled_features', 'signer_name', 'signer_title',
    ];

    protected $casts = [
        'tolerance' => 'integer',
        'work_days' => 'array',
        'counts_from' => 'date',
        'disabled_features' => 'array',
    ];

    protected $attributes = [
        'tolerance' => 0,
        'work_days' => '[1,2,3,4,5]',
        'disabled_features' => '[]',
    ];

    /**
     * Pengaturan perusahaan yang sedang dibuka. Belum tersimpan kalau superadmin belum pernah mengisinya.
     */
    public static function current(): self
    {
        return self::query()->firstOrNew();
    }

    public static function allows(EmployeeFeature $feature): bool
    {
        return ! in_array($feature->value, self::current()->disabled_features ?? [], true);
    }

    public function inTimeFor(MemberType $type): ?string
    {
        return $this->time($type === MemberType::Intern ? $this->intern_in_time ?? $this->in_time : $this->in_time);
    }

    public function outTimeFor(MemberType $type): ?string
    {
        return $this->time($type === MemberType::Intern ? $this->intern_out_time ?? $this->out_time : $this->out_time);
    }

    public function hasSchedule(): bool
    {
        return $this->in_time !== null;
    }

    public function isWorkDay(Carbon $date): bool
    {
        return in_array($date->dayOfWeekIso, array_map(intval(...), $this->work_days ?? []), true);
    }

    private function time(?string $value): ?string
    {
        return $value ? substr($value, 0, 5) : null;
    }
}
