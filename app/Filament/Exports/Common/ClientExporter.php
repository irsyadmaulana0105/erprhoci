<?php

namespace App\Filament\Exports\Common;

use App\Models\Common\Client;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

class ClientExporter extends Exporter
{
    protected static ?string $model = Client::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')
                ->label('Nama'),
            ExportColumn::make('account_number')
                ->label('Nomor akun'),
            ExportColumn::make('primaryContact.full_name')
                ->label('Kontak utama'),
            ExportColumn::make('primaryContact.email')
                ->label('Email'),
            ExportColumn::make('primaryContact.first_available_phone')
                ->label('Telepon'),
            ExportColumn::make('currency_code')
                ->label('Mata uang'),
            ExportColumn::make('balance')
                ->label('Belum dibayar') // TODO: Potentially find an easier way to calculate this
                ->state(function (Client $record) {
                    return $record->invoices()
                        ->unpaid()
                        ->get()
                        ->sumMoneyInDefaultCurrency('amount_due');
                })
                ->money(),
            ExportColumn::make('overdue_amount')
                ->label('Lewat jatuh tempo')
                ->state(function (Client $record) {
                    return $record->invoices()
                        ->overdue()
                        ->get()
                        ->sumMoneyInDefaultCurrency('amount_due');
                })
                ->money(),
            ExportColumn::make('billingAddress.address_string')
                ->label('Alamat penagihan')
                ->enabledByDefault(false),
            ExportColumn::make('billingAddress.address_line_1')
                ->label('Alamat penagihan baris 1'),
            ExportColumn::make('billingAddress.address_line_2')
                ->label('Alamat penagihan baris 2'),
            ExportColumn::make('billingAddress.city')
                ->label('Kota penagihan'),
            ExportColumn::make('billingAddress.state.name')
                ->label('Provinsi penagihan'),
            ExportColumn::make('billingAddress.postal_code')
                ->label('Kode pos penagihan'),
            ExportColumn::make('billingAddress.country.name')
                ->label('Negara penagihan'),
            ExportColumn::make('shippingAddress.recipient')
                ->label('Penerima')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.phone')
                ->label('Telepon pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.address_string')
                ->label('Alamat pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.address_line_1')
                ->label('Alamat pengiriman baris 1')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.address_line_2')
                ->label('Alamat pengiriman baris 2')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.city')
                ->label('Kota pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.state.name')
                ->label('Provinsi pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.postal_code')
                ->label('Kode pos pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.country.name')
                ->label('Negara pengiriman')
                ->enabledByDefault(false),
            ExportColumn::make('shippingAddress.notes')
                ->label('Catatan pengiriman')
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
        $body = number_format($export->successful_rows, 0, ',', '.') . ' baris data klien siap diunduh.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount, 0, ',', '.') . ' baris gagal diekspor.';
        }

        return $body;
    }
}
