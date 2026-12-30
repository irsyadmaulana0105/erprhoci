<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Bagian Aplikasi karyawan yang bisa dimatikan superadmin. Absen, riwayat, dan profil selalu ada.
 */
enum EmployeeFeature: string implements HasDescription, HasLabel
{
    case Tasks = 'tugas';
    case Leave = 'izin';
    case Reimbursement = 'reimburse';
    case IdentityCard = 'kartu';
    case Certificate = 'surat-keterangan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tasks => 'Tugas',
            self::Leave => 'Izin dan dinas luar',
            self::Reimbursement => 'Reimburse',
            self::IdentityCard => 'Kartu identitas',
            self::Certificate => 'Surat keterangan kerja',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Tasks => 'Tugas saya dan Bagi tugas.',
            self::Leave => 'Pengajuan sakit, izin, cuti, dan dinas luar, serta daftar persetujuannya.',
            self::Reimbursement => 'Pengajuan ganti uang pribadi. Yang sudah masuk tetap bisa diproses di Opex & capex.',
            self::IdentityCard => 'Kartu yang bisa dicetak atau diunduh.',
            self::Certificate => 'Karyawan menerbitkan sendiri suratnya, lalu ditandatangani.',
        };
    }
}
