<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use CompanyOwned;

    protected $fillable = ['company_id', 'date', 'name'];

    protected $casts = ['date' => 'date'];
}
