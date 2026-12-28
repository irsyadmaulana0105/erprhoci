<?php

namespace App\Services\Rochi;

use App\Models\Rochi\WorkPlace;
use Illuminate\Validation\ValidationException;

/**
 * Selama belum ada lokasi yang didaftarkan, absen diterima dari mana saja.
 */
class WorkPlaceService
{
    // Pembacaan yang lebih kasar dari ini biasanya bukan dari GPS, jadi tidak bisa membuktikan orangnya di kantor.
    private const MAX_ACCURACY = 150;

    // Di dalam gedung GPS sering meleset puluhan meter.
    private const TOLERANCE = 50;

    /**
     * @return ?string nama lokasi, atau null kalau absen tidak dibatasi
     *
     * @throws ValidationException
     */
    public function verify(float $latitude, float $longitude, int $accuracy): ?string
    {
        $places = WorkPlace::query()->get();

        if ($places->isEmpty()) {
            return null;
        }

        if ($accuracy > self::MAX_ACCURACY) {
            $this->refuse('Lokasi belum cukup tepat. Pakai HP dengan GPS menyala, mendekat ke jendela, lalu coba lagi.');
        }

        $margin = min($accuracy, self::TOLERANCE);
        $distance = static fn (WorkPlace $place) => $place->distanceTo($latitude, $longitude);
        $inside = $places->filter(static fn (WorkPlace $place) => $distance($place) <= $place->radius + $margin)->sortBy($distance)->first();

        if ($inside) {
            return $inside->name;
        }

        $nearest = $places->sortBy($distance)->first();
        $this->refuse('Anda di luar area kantor, sekitar ' . self::readable($distance($nearest)) . " dari {$nearest->name}. Absen hanya bisa di lokasi kerja.");
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['place' => $message]);
    }

    private static function readable(int $meters): string
    {
        return $meters < 1000 ? "{$meters} m" : number_format($meters / 1000, 1, ',', '.') . ' km';
    }
}
