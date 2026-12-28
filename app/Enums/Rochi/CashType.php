<?php

namespace App\Enums\Rochi;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum CashType: string implements HasDescription, HasLabel
{
    case Income = 'pemasukan';
    case Operational = 'operasional';
    case Salary = 'gaji';
    case Reimbursement = 'reimburse';
    case Capex = 'capex';

    public function getLabel(): string
    {
        return match ($this) {
            self::Income => 'Pemasukan',
            self::Operational => 'Operasional (opex)',
            self::Salary => 'Gaji (opex)',
            self::Reimbursement => 'Reimburse (opex)',
            self::Capex => 'Capex',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Income => 'Uang yang diterima, misalnya DP atau pelunasan dari klien.',
            self::Operational => 'Biaya rutin, misalnya listrik, sewa, bensin.',
            self::Salary => 'Gaji, lembur, bonus, dan THR per orang.',
            self::Reimbursement => 'Uang pribadi karyawan yang harus diganti.',
            self::Capex => 'Aset yang dipakai lama, misalnya mesin, kendaraan, laptop.',
        };
    }

    public function personLabel(): string
    {
        return match ($this) {
            self::Income => 'Diterima dari',
            self::Salary => 'Nama karyawan',
            self::Reimbursement => 'Diganti ke',
            default => 'Dibayar ke',
        };
    }

    public function isForEmployee(): bool
    {
        return $this === self::Salary || $this === self::Reimbursement;
    }

    public function canComeFromOrder(): bool
    {
        return $this === self::Operational || $this === self::Capex;
    }

    /**
     * @return array<string>
     */
    public function suggestedCategories(): array
    {
        return match ($this) {
            self::Income => ['DP klien', 'Termin', 'Pelunasan', 'Tambahan modal', 'Pendapatan lain'],
            self::Operational => ['Sewa', 'Listrik, air, dan internet', 'Transportasi', 'Bahan proyek', 'Bahan habis pakai', 'Perawatan', 'Pajak'],
            self::Salary => ['Gaji pokok', 'Lembur', 'Bonus', 'THR', 'Uang saku magang'],
            self::Reimbursement => ['Transportasi', 'Makan', 'Penginapan', 'Bahan proyek', 'Kesehatan'],
            self::Capex => ['Mesin dan alat', 'Kendaraan', 'Komputer', 'Bangunan', 'Perabot'],
        };
    }

    /**
     * @return array<self>
     */
    public static function opex(): array
    {
        return [self::Operational, self::Salary, self::Reimbursement];
    }
}
