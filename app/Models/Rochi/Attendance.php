<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Enums\Rochi\MemberType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use CompanyOwned;

    protected $fillable = [
        'company_id', 'user_id', 'member_type', 'date', 'activity', 'learning', 'obstacle', 'correction',
        'in_at', 'in_latitude', 'in_longitude', 'in_accuracy',
        'out_at', 'out_latitude', 'out_longitude', 'out_accuracy',
    ];

    protected $attributes = [
        'member_type' => 'karyawan',
    ];

    protected $casts = [
        'member_type' => MemberType::class,
        'date' => 'date',
        'in_at' => 'datetime',
        'out_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function duration(): ?string
    {
        if (! $this->out_at) {
            return null;
        }

        $minutes = (int) $this->in_at->diffInMinutes($this->out_at);

        return intdiv($minutes, 60) . ' jam ' . ($minutes % 60) . ' menit';
    }

    public function mapUrl(string $side): ?string
    {
        $latitude = $this->{"{$side}_latitude"};

        return $latitude === null ? null : "https://www.google.com/maps?q={$latitude},{$this->{"{$side}_longitude"}}";
    }
}
