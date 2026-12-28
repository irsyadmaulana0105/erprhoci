<?php

namespace App\Models\Rochi;

use App\Concerns\CompanyOwned;
use Illuminate\Database\Eloquent\Model;

class WorkPlace extends Model
{
    use CompanyOwned;

    protected $fillable = ['company_id', 'name', 'latitude', 'longitude', 'radius'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius' => 'integer',
    ];

    /**
     * Jarak dalam meter dengan rumus haversine.
     */
    public function distanceTo(float $latitude, float $longitude): int
    {
        $halfLatitude = deg2rad($latitude - $this->latitude) / 2;
        $halfLongitude = deg2rad($longitude - $this->longitude) / 2;
        $a = sin($halfLatitude) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * sin($halfLongitude) ** 2;

        return (int) round(2 * 6_371_000 * asin(min(1, sqrt($a))));
    }

    public function mapUrl(): string
    {
        return "https://www.google.com/maps?q={$this->latitude},{$this->longitude}";
    }
}
