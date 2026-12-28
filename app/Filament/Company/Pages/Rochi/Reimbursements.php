<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\CashType;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Models\Rochi\CashEntry;
use App\Services\Rochi\ReimbursementService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Reimbursements extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/reimburse';

    protected static ?string $title = 'Reimburse';

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string $view = 'filament.company.rochi.reimbursements';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')
                ->label('Ajukan reimburse')
                ->modalHeading('Ajukan reimburse')
                ->modalSubmitActionLabel('Kirim pengajuan')
                ->form([
                    TextInput::make('description')->label('Untuk apa')->placeholder('Misalnya bensin ke lokasi pemasangan')->required()->maxLength(255),
                    CashEntryResource::amountField(),
                    DatePicker::make('date')->label('Tanggal pengeluaran')->default(static fn () => company_today()->toDateString())->maxDate(static fn () => company_today()->toDateString())->required(),
                    TextInput::make('category')->label('Kategori')->required()->maxLength(100)->datalist(CashType::Reimbursement->suggestedCategories())->helperText('Pilih dari saran atau ketik kategori lain.'),
                    CashEntryResource::receiptField()->helperText('Kalau tidak ada bukti, jelaskan di catatan.'),
                    Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000),
                ])
                ->action(static function (array $data, ReimbursementService $service) {
                    $service->submit(auth()->user(), $data);

                    Notification::make()->success()->title('Pengajuan terkirim')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static fn () => CashEntry::query()->where('requested_by', auth()->id()))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('j M Y'),
                Tables\Columns\TextColumn::make('description')->label('Untuk apa')->description(static fn (CashEntry $record) => $record->category)->wrap()->weight('medium'),
                Tables\Columns\TextColumn::make('amount')->label('Jumlah')->formatStateUsing(static fn (int $state) => Overview::money($state)),
                Tables\Columns\TextColumn::make('state')
                    ->label('Status')
                    ->state(static fn (CashEntry $record) => $record->paymentStatus())
                    ->description(static fn (CashEntry $record) => $record->rejected_reason)
                    ->wrap(),
                CashEntryResource::receiptColumn(),
            ])
            ->actions([
                Tables\Actions\Action::make('cancel')
                    ->label('Batalkan')
                    ->color('danger')
                    ->visible(static fn (CashEntry $record) => $record->isAwaitingPayment())
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan pengajuan ini?')
                    ->modalDescription(static fn (CashEntry $record) => "{$record->description} akan dihapus dari daftar.")
                    ->modalSubmitActionLabel('Batalkan pengajuan')
                    ->action(static fn (CashEntry $record, ReimbursementService $service) => $service->cancel(auth()->user(), $record)),
            ])
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Tekan Ajukan reimburse kalau Anda memakai uang pribadi untuk pekerjaan.');
    }
}
