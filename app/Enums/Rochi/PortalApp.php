<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum PortalApp: string implements HasDescription, HasLabel
{
    case Documents = 'dokumen';
    case Projects = 'proyek';
    case Attendance = 'absensi';
    case Cash = 'biaya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Documents => 'Dokumen',
            self::Projects => 'Tracking proyek',
            self::Attendance => 'Absensi',
            self::Cash => 'Opex & capex',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Documents => 'Penawaran, PO, surat jalan, katalog, klien, dan pemasok',
            self::Projects => 'Jadwal, tugas, dan progres proyek',
            self::Attendance => 'Jam masuk, jam pulang, dan lokasinya',
            self::Cash => 'Pemasukan, gaji, reimburse, biaya operasional, dan aset',
        };
    }
}
