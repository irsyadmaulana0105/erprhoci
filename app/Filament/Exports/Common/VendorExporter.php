<?php

namespace App\Filament\Exports\Common;

use App\Enums\Accounting\BillStatus;
use App\Models\Common\Vendor;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

class VendorExporter extends Exporter
{
    protected static ?string $model = Vendor::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')
                ->label('Nama'),
            ExportColumn::make('type')
                ->label('Jenis')
                ->enum(),
            ExportColumn::make('contractor_type')
                ->label('Jenis kontraktor')
                ->enum(),
            ExportColumn::make('account_number')
                ->label('Nomor akun'),
            ExportColumn::make('contact.full_name')
                ->label('Kontak utama'),
            ExportColumn::make('contact.email')
                ->label('Email'),
            ExportColumn::make('contact.first_available_phone')
                ->label('Telepon'),
            ExportColumn::make('currency_code')
                ->label('Mata uang'),
            ExportColumn::make('balance')
                ->label('Belum dibayar')
                ->state(function (Vendor $record) {
                    return $record->bills()
                        ->unpaid()
                        ->get()
                        ->sumMoneyInDefaultCurrency('amount_due');
                })
                ->money(),
            ExportColumn::make('overdue_amount')
                ->label('Lewat jatuh tempo')
                ->state(function (Vendor $record) {
                    return $record->bills()
                        ->where('status', BillStatus::Overdue)
                        ->get()
                        ->sumMoneyInDefaultCurrency('amount_due');
                })
                ->money(),
            ExportColumn::make('address.address_string')
                ->label('Alamat')
                ->enabledByDefault(false),
            ExportColumn::make('address.address_line_1')
                ->label('Alamat baris 1'),
            ExportColumn::make('address.address_line_2')
                ->label('Alamat baris 2'),
            ExportColumn::make('address.city')
                ->label('Kota'),
            ExportColumn::make('address.state.name')
                ->label('Provinsi'),
            ExportColumn::make('address.postal_code')
                ->label('Kode pos'),
            ExportColumn::make('address.country.name')
                ->label('Negara'),
            ExportColumn::make('ssn')
                ->label('SSN')
                ->enabledByDefault(false),
            ExportColumn::make('ein')
                ->label('EIN')
                ->enabledByDefault(false),
            ExportColumn::make('website')
                ->label('Situs web')
                ->enabledByDefault(false),
            ExportColumn::make('notes')
                ->label('Catatan')
                ->enabledByDefault(false),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = number_format($export->successful_rows, 0, ',', '.') . ' baris data pemasok siap diunduh.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount, 0, ',', '.') . ' baris gagal diekspor.';
        }

        return $body;
    }
}
