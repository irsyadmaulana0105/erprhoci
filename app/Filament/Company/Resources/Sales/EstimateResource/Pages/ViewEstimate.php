<?php

namespace App\Filament\Company\Resources\Sales\EstimateResource\Pages;

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Sales\ClientResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Filament\Infolists\Components\BannerEntry;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\DeliveryNote;
use App\Services\Rochi\AppAccess;
use Filament\Actions;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;
use Illuminate\Support\HtmlString;

class ViewEstimate extends ViewRecord
{
    protected static string $resource = EstimateResource::class;

    protected $listeners = [
        'refresh' => '$refresh',
    ];

    protected function getHeaderActions(): array
    {
        return [
            Estimate::getPrintDocumentAction(),
            Actions\Action::make('editLetter')
                ->label('Ubah di surat')
                ->color('gray')
                ->icon('heroicon-m-pencil-square')
                ->visible(static fn (Estimate $record) => auth()->user()->can('update', $record))
                ->url(static fn (Estimate $record) => route('rochi.print.quotation', ['id' => $record->id, 'ubah' => 1]), shouldOpenInNewTab: true),
            Actions\EditAction::make()
                ->label('Ubah penawaran')
                ->outlined(),
            Actions\ActionGroup::make([
                Actions\ActionGroup::make([
                    Estimate::getApproveDraftAction(),
                    Estimate::getMarkAsSentAction(),
                    Estimate::getMarkAsAcceptedAction(),
                    Estimate::getMarkAsDeclinedAction(),
                    Estimate::getReplicateAction(),
                    Estimate::getConvertToInvoiceAction(),
                    Actions\Action::make('createDeliveryNote')
                        ->label('Buat surat jalan')
                        ->icon('heroicon-m-truck')
                        ->visible(static fn (Estimate $record) => $record->wasAccepted())
                        ->requiresConfirmation()
                        ->modalDescription('Semua barang di penawaran ini disalin ke surat jalan baru. Jumlahnya masih bisa diubah.')
                        ->action(static fn (Estimate $record) => redirect(DeliveryNoteResource::getUrl('edit', ['record' => DeliveryNote::createFromEstimate($record)]))),
                    Actions\Action::make('createProject')
                        ->label('Buat proyek')
                        ->icon('heroicon-m-calendar-days')
                        ->visible(static fn (Estimate $record) => $record->wasAccepted() && AppAccess::allows(PortalApp::Projects))
                        ->url(static fn (Estimate $record) => ProjectResource::getUrl('create', ['estimate' => $record->id])),
                ])->dropdown(false),
                Actions\DeleteAction::make(),
            ])
                ->label('Tindakan')
                ->button()
                ->outlined()
                ->dropdownPlacement('bottom-end')
                ->icon('heroicon-m-chevron-down')
                ->iconPosition(IconPosition::After),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                BannerEntry::make('inactiveAdjustments')
                    ->label('Pajak atau diskon nonaktif')
                    ->warning()
                    ->icon('heroicon-o-exclamation-triangle')
                    ->visible(fn (Estimate $record) => $record->hasInactiveAdjustments() && $record->canBeApproved())
                    ->columnSpanFull()
                    ->description(function (Estimate $record) {
                        $inactiveAdjustments = collect();

                        foreach ($record->lineItems as $lineItem) {
                            foreach ($lineItem->adjustments as $adjustment) {
                                if ($adjustment->isInactive() && $inactiveAdjustments->doesntContain($adjustment->name)) {
                                    $inactiveAdjustments->push($adjustment->name);
                                }
                            }
                        }

                        $adjustmentsList = $inactiveAdjustments->map(static function ($name) {
                            return "<span class='font-medium'>{$name}</span>";
                        })->join(', ');

                        $output = "<p class='text-sm'>Ganti dulu pajak atau diskon nonaktif ini: {$adjustmentsList}</p>";

                        return new HtmlString($output);
                    }),
                Section::make('Isi penawaran')
                    ->columns(4)
                    ->schema([
                        Grid::make(1)
                            ->schema([
                                TextEntry::make('estimate_number')
                                    ->label('Nomor'),
                                TextEntry::make('status')
                                    ->badge(),
                                TextEntry::make('client.name')
                                    ->label('Klien')
                                    ->url(static fn (Estimate $record) => $record->client_id ? ClientResource::getUrl('view', ['record' => $record->client_id]) : null)
                                    ->link(),
                                TextEntry::make('expiration_date')
                                    ->label('Berlaku sampai')
                                    ->asRelativeDay(),
                                TextEntry::make('approved_at')
                                    ->label('Disiapkan')
                                    ->date(),
                                TextEntry::make('last_sent_at')
                                    ->label('Terkirim')
                                    ->date(),
                                TextEntry::make('accepted_at')
                                    ->label('Disetujui klien')
                                    ->date(),
                            ])->columnSpan(1),
                        ViewEntry::make('letter_preview')
                            ->hiddenLabel()
                            ->view('filament.company.rochi.letter-preview')
                            ->columnSpan(3),
                    ]),
            ]);
    }
}
