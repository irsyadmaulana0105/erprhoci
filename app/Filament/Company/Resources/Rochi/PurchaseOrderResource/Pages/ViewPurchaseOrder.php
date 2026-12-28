<?php

namespace App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;

use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Models\Rochi\PurchaseOrder;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected $listeners = [
        'refresh' => '$refresh',
    ];

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('markAsSent')
                ->label('Tandai sudah dikirim')
                ->visible(static fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Draft)
                ->requiresConfirmation()
                ->modalDescription('Setelah ditandai terkirim, isi PO tidak bisa diubah lagi.')
                ->successNotificationTitle('PO ditandai terkirim')
                ->action(static function (PurchaseOrder $record, Actions\Action $action) {
                    $record->markAsSent();
                    $action->success();
                }),
            Actions\Action::make('markAsReceived')
                ->label('Tandai barang diterima')
                ->visible(static fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Sent)
                ->requiresConfirmation()
                ->successNotificationTitle('Barang ditandai diterima')
                ->action(static function (PurchaseOrder $record, Actions\Action $action) {
                    $record->markAsReceived();
                    $action->success();
                }),
            Actions\Action::make('print')
                ->label('Periksa dan cetak')
                ->color('gray')
                ->icon('heroicon-m-printer')
                ->url(static fn (PurchaseOrder $record) => route('rochi.print.purchase-order', $record), shouldOpenInNewTab: true),
            Actions\Action::make('editLetter')
                ->label('Ubah di surat')
                ->color('gray')
                ->icon('heroicon-m-pencil-square')
                ->visible(static fn (PurchaseOrder $record) => auth()->user()->can('update', $record))
                ->url(static fn (PurchaseOrder $record) => route('rochi.print.purchase-order', ['id' => $record->id, 'ubah' => 1]), shouldOpenInNewTab: true),
            // Closure dipakai supaya tombol ikut berubah begitu status diganti, tanpa muat ulang.
            Actions\EditAction::make()
                ->color('gray')
                ->visible(static fn (PurchaseOrder $record) => $record->isEditable()),
            Actions\Action::make('cancel')
                ->label('Batalkan PO')
                ->color('danger')
                ->visible(static fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Sent)
                ->requiresConfirmation()
                ->successNotificationTitle('PO dibatalkan')
                ->action(static function (PurchaseOrder $record, Actions\Action $action) {
                    $record->cancel();
                    $action->success();
                }),
            Actions\DeleteAction::make()
                ->visible(static fn (PurchaseOrder $record) => auth()->user()->can('delete', $record)),
        ];
    }
}
