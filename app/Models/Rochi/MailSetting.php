<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Models\Company;
use App\Scopes\CurrentCompanyScope;
use Illuminate\Database\Eloquent\Model;

class MailSetting extends Model
{
    use CompanyOwned;

    protected $fillable = ['company_id', 'sender_name', 'email', 'password', 'host', 'port'];

    protected $hidden = ['password'];

    protected $casts = [
        'password' => 'encrypted',
        'port' => 'integer',
    ];

    public static function of(Company $company): ?self
    {
        return self::query()->withoutGlobalScope(CurrentCompanyScope::class)->where('company_id', $company->id)->first();
    }
}
