<?php

namespace App\Services\Rochi;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Membaca catatan yang ditulis deploy/backup.sh setiap kali backup berhasil.
 */
class BackupStatus
{
    // Backup berjalan sekali sehari, jadi lebih dari ini berarti ada yang terlewat.
    private const LATE_HOURS = 36;

    /**
     * Null berarti server ini tidak memakai backup otomatis, misalnya laptop pengembang.
     *
     * @return array{text: string, isProblem: bool}|null
     */
    public static function current(): ?array
    {
        $path = storage_path('app/backup.json');

        if (! is_file($path)) {
            return app()->isProduction() ? ['text' => 'Backup otomatis belum berjalan. Jalankan pemasangan di server sekali lagi.', 'isProblem' => true] : null;
        }

        try {
            $status = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $at = Carbon::parse($status['at'])->timezone(company_now()->timezone);
        } catch (Throwable) {
            return ['text' => 'Catatan backup tidak bisa dibaca. Periksa /var/log/rochi-backup.log di server.', 'isProblem' => true];
        }

        $time = "Backup terakhir {$at->locale('id')->translatedFormat('j F Y, H.i')}.";

        return match (true) {
            $at->lt(now()->subHours(self::LATE_HOURS)) => ['text' => "{$time} Backup setelah itu gagal. Periksa /var/log/rochi-backup.log di server.", 'isProblem' => true],
            ($status['second'] ?? null) === 'failed' => ['text' => "{$time} Salinan ke disk kedua gagal. Periksa apakah disknya terpasang.", 'isProblem' => true],
            ($status['second'] ?? null) === 'ok' => ['text' => "{$time} Salinan keduanya ada di disk lain.", 'isProblem' => false],
            default => ['text' => "{$time} Salinannya baru ada di server ini, jadi ikut hilang kalau disknya rusak.", 'isProblem' => true],
        };
    }
}
