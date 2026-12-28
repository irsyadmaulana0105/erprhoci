<?php

namespace App\Enums\Rochi;

use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Company;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum PortalApp: string implements HasDescription, HasLabel
{
    case Documents = 'dokumen';
    case Attendance = 'absensi';
    case Projects = 'proyek';
    case Cash = 'biaya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Documents => 'Dokumen',
            self::Projects => 'Tracking proyek',
            self::Attendance => 'Aplikasi karyawan',
            self::Cash => 'Opex & capex',
        };
    }

    /**
     * Alamat pendek aplikasi ini, misalnya /dokumen.
     */
    public function path(): string
    {
        return match ($this) {
            self::Attendance => 'karyawan',
            self::Cash => 'opex-capex',
            default => $this->value,
        };
    }

    public function getUrl(Company $company): string
    {
        $page = match ($this) {
            self::Documents => EstimateResource::class,
            self::Projects => ProjectResource::class,
            self::Attendance => EmployeeHome::class,
            self::Cash => CashEntryResource::class,
        };

        return $page::getUrl(panel: 'company', tenant: $company);
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Documents => 'Penawaran, PO, surat jalan, klien, dan pemasok',
            self::Projects => 'Jadwal, tugas, dan progres proyek',
            self::Attendance => 'Absen dengan lokasi, tugas, riwayat, reimburse, dan kartu identitas',
            self::Cash => 'Pemasukan, gaji, reimburse, biaya operasional, dan aset',
        };
    }
}
