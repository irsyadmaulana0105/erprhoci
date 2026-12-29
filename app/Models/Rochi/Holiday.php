<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use App\Enums\Rochi\HolidayType;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use CompanyOwned;

    protected $fillable = ['company_id', 'date', 'type', 'name'];

    protected $casts = ['date' => 'date', 'type' => HolidayType::class];

    protected $attributes = ['type' => 'nasional'];

    /**
     * Daftar resmi pemerintah per tahun, lalu per jenis, dengan tanggal sebagai kunci.
     *
     * @return array<int, array<string, array<string, string>>>
     */
    public static function official(): array
    {
        return require resource_path('data/hari-libur.php');
    }

    public function label(): string
    {
        return $this->type === HolidayType::Joint ? "Cuti bersama {$this->name}" : $this->name;
    }
}
