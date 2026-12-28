<?php

namespace App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;

use App\Enums\Rochi\DeliveryNoteStatus;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Models\Rochi\DeliveryNote;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;

class ViewDeliveryNote extends ViewRecord
{
    protected static string $resource = DeliveryNoteResource::class;

    protected $listeners = [
        'refresh' => '$refresh',
    ];

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('markAsSent')
                ->label('Tandai berangkat')
                ->visible(static fn (DeliveryNote $record) => $record->status === DeliveryNoteStatus::Draft)
                ->requiresConfirmation()
                ->modalDescription('Setelah berangkat, isi surat jalan tidak bisa diubah lagi.')
                ->successNotificationTitle('Surat jalan ditandai berangkat')
                ->action(static function (DeliveryNote $record, Actions\Action $action) {
                    $record->markAsSent();
                    $action->success();
                }),
            Actions\Action::make('markAsReceived')
                ->label('Konfirmasi diterima')
                ->visible(static fn (DeliveryNote $record) => $record->status === DeliveryNoteStatus::Sent)
                ->form([
                    TextInput::make('received_by')->label('Nama yang menerima barang')->required()->maxLength(255),
                ])
                ->fillForm(static fn (DeliveryNote $record) => ['received_by' => $record->recipient_name])
                ->successNotificationTitle('Penerimaan barang dicatat')
                ->action(static function (DeliveryNote $record, array $data, Actions\Action $action) {
                    $record->markAsReceived($data['received_by']);
                    $action->success();
                }),
            Actions\Action::make('print')
                ->label('Periksa dan cetak')
                ->color('gray')
                ->icon('heroicon-m-printer')
                ->url(static fn (DeliveryNote $record) => route('rochi.print.delivery-note', $record), shouldOpenInNewTab: true),
            // Closure dipakai supaya tombol ikut berubah begitu status diganti, tanpa muat ulang.
            Actions\EditAction::make()
                ->color('gray')
                ->visible(static fn (DeliveryNote $record) => $record->isEditable()),
            Actions\DeleteAction::make()
                ->visible(static fn (DeliveryNote $record) => auth()->user()->can('delete', $record)),
        ];
    }
}
