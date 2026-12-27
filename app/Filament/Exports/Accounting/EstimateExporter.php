<?php

namespace App\Filament\Exports\Accounting;

use App\Models\Accounting\Estimate;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

class EstimateExporter extends Exporter
{
    protected static ?string $model = Estimate::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('estimate_number')
                ->label('Nomor penawaran'),
            ExportColumn::make('date')
                ->label('Tanggal')
                ->date(),
            ExportColumn::make('expiration_date')
                ->label('Berlaku sampai')
                ->date(),
            ExportColumn::make('client.name')
                ->label('Klien'),
            ExportColumn::make('status')
                ->label('Status')
                ->enum(),
            ExportColumn::make('total')
                ->label('Total')
                ->money(),
            ExportColumn::make('subtotal')
                ->label('Subtotal')
                ->money(),
            ExportColumn::make('tax_total')
                ->label('Total pajak')
                ->money(),
            ExportColumn::make('discount_total')
                ->label('Total diskon')
                ->money(),
            ExportColumn::make('discount_rate')
                ->label('Tarif diskon'),
            ExportColumn::make('currency_code')
                ->label('Mata uang'),
            ExportColumn::make('reference_number')
                ->label('Nomor referensi'),
            ExportColumn::make('approved_at')
                ->label('Disetujui pada')
                ->dateTime(),
            ExportColumn::make('accepted_at')
                ->label('Diterima klien pada')
                ->dateTime(),
            ExportColumn::make('declined_at')
                ->label('Ditolak pada')
                ->dateTime(),
            ExportColumn::make('converted_at')
                ->label('Dijadikan faktur pada')
                ->dateTime(),
            ExportColumn::make('last_sent_at')
                ->label('Terakhir dikirim pada')
                ->dateTime(),
            ExportColumn::make('discount_method')
                ->label('Metode diskon')
                ->enabledByDefault(false)
                ->enum(),
            ExportColumn::make('discount_computation')
                ->label('Perhitungan diskon')
                ->enabledByDefault(false)
                ->enum(),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = number_format($export->successful_rows, 0, ',', '.') . ' baris data penawaran siap diunduh.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount, 0, ',', '.') . ' baris gagal diekspor.';
        }

        return $body;
    }
}
