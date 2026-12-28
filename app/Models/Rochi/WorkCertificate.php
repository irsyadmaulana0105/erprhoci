<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Concerns\HasLetterNumber;
use App\Enums\Rochi\MemberType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkCertificate extends Model
{
    use CompanyOwned;
    use HasLetterNumber;

    protected $fillable = [
        'company_id', 'user_id', 'number', 'date', 'purpose', 'name', 'job_title', 'employee_number', 'member_type', 'start_date', 'signer_name', 'signer_title',
    ];

    protected $casts = [
        'date' => 'date',
        'start_date' => 'date',
        'member_type' => MemberType::class,
    ];

    public static function numberPrefix(): string
    {
        return 'SKK';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
