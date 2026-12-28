<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;
use App\Filament\Forms\Components\CreateOfferingSelect;
use App\Filament\Forms\Components\CreateVendorSelect;
use App\Filament\Forms\Components\LetterNumberInput;
use App\Filament\Forms\Components\LetterSignatory;
use App\Models\Common\Offering;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\AppAccess;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $slug = 'purchase-orders';

    protected static ?string $modelLabel = 'purchase order';

    protected static ?string $pluralModelLabel = 'Purchase order';

    protected static ?string $navigationLabel = 'Purchase order';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data PO')
                ->columns(2)
                ->schema([
                    CreateVendorSelect::make('vendor_id')
                        ->label('Pemasok')
                        ->required(),
                    LetterNumberInput::make('number')
                        ->label('Nomor PO'),
                    Forms\Components\TextInput::make('attention')
                        ->label('PIC pemasok')
                        ->maxLength(120),
                    Forms\Components\TextInput::make('quote_reference')
                        ->label('Nomor penawaran pemasok')
                        ->maxLength(120),
                    Forms\Components\DatePicker::make('date')
                        ->label('Tanggal PO')
                        ->default(static fn () => company_today()->toDateString())
                        ->required(),
                    Forms\Components\DatePicker::make('expected_date')
                        ->label('Barang diharapkan tiba')
                        ->afterOrEqual('date')
                        ->helperText('Dipakai untuk pengingat keterlambatan.'),
                    Forms\Components\Select::make('project_id')
                        ->label('Untuk proyek')
                        ->relationship('project', 'name')
                        ->getOptionLabelFromRecordUsing(static fn (Project $record) => "{$record->number} {$record->name}")
                        ->searchable(['number', 'name'])
                        ->preload(),
                    Forms\Components\TextInput::make('tax_rate')
                        ->label('PPN')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->default(0)
                        ->required()
                        ->suffix('%'),
                    Forms\Components\TextInput::make('payment_terms')
                        ->label('Syarat pembayaran')
                        ->placeholder('Misalnya DP 50%, pelunasan 50% setelah barang diterima')
                        ->maxLength(500)
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('delivery_address')
                        ->label('Alamat pengiriman')
                        ->rows(3)
                        ->maxLength(1000)
                        ->columnSpanFull(),
                ]),
            Forms\Components\Section::make('Barang yang dipesan')
                ->schema([
                    Forms\Components\Repeater::make('items')
                        ->hiddenLabel()
                        ->relationship()
                        ->orderColumn('sort')
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Tambah barang')
                        ->columns(12)
                        ->schema([
                            CreateOfferingSelect::make('offering_id')
                                ->label('Dari katalog')
                                ->live()
                                ->afterStateUpdated(static function (Forms\Set $set, ?string $state) {
                                    if ($offering = Offering::find($state)) {
                                        $summary = $offering->summary();
                                        $set('description', $offering->name);
                                        $set('specification', $summary === $offering->name ? null : $summary);
                                        $set('unit', $offering->unit);
                                    }
                                })
                                ->columnSpan(['default' => 12, 'lg' => 3]),
                            Forms\Components\TextInput::make('code')
                                ->label('Kode atau tipe')
                                ->maxLength(60)
                                ->columnSpan(['default' => 12, 'lg' => 2]),
                            Forms\Components\TextInput::make('description')
                                ->label('Nama barang')
                                ->required()
                                ->maxLength(255)
                                ->columnSpan(['default' => 12, 'lg' => 7]),
                            Forms\Components\Textarea::make('specification')
                                ->label('Spesifikasi')
                                ->rows(2)
                                ->autosize()
                                ->maxLength(2000)
                                ->columnSpan(12),
                            Forms\Components\TextInput::make('quantity')
                                ->label('Jumlah')
                                ->numeric()
                                ->minValue(0.01)
                                ->maxValue(9999999999)
                                ->default(1)
                                ->required()
                                ->columnSpan(['default' => 6, 'lg' => 3]),
                            Forms\Components\TextInput::make('unit')
                                ->label('Satuan')
                                ->maxLength(30)
                                ->columnSpan(['default' => 6, 'lg' => 3]),
                            Forms\Components\TextInput::make('unit_price')
                                ->label('Harga satuan')
                                ->money()
                                ->default(0)
                                ->required()
                                ->columnSpan(['default' => 12, 'lg' => 6]),
                        ]),
                    Forms\Components\TextInput::make('discount_total')
                        ->label('Diskon')
                        ->money()
                        ->default(0)
                        ->helperText('Dikurangkan sebelum PPN. Biarkan 0 kalau tidak ada.'),
                ]),
            Forms\Components\Section::make('Catatan')
                ->schema([
                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan untuk pemasok')
                        ->rows(3)
                        ->maxLength(2000),
                ]),
            Forms\Components\Section::make('Penanda tangan')
                ->columns(2)
                ->schema(LetterSignatory::fields(['po_maker' => 'Dibuat oleh', 'po_approver' => 'Disetujui oleh'])),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $money = static fn (?int $state, PurchaseOrder $record) => CurrencyConverter::formatCentsToMoney($state ?? 0, $record->currency_code);

        return $infolist->schema([
            Infolists\Components\Section::make('Data PO')
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                ->schema([
                    Infolists\Components\TextEntry::make('vendor.name')->label('Pemasok')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('date')->label('Tanggal PO')->date('j M Y'),
                    Infolists\Components\TextEntry::make('expected_date')->label('Barang diharapkan tiba')->date('j M Y')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('project.name')
                        ->label('Untuk proyek')
                        ->placeholder('Tidak terkait proyek')
                        ->url(static fn (PurchaseOrder $record) => $record->project_id && AppAccess::allows(PortalApp::Projects) ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                    Infolists\Components\TextEntry::make('delivery_address')->label('Alamat pengiriman')->placeholder('Belum diisi')->columnSpan(['sm' => 2]),
                ]),
            Infolists\Components\Section::make('Surat')
                ->schema([
                    Infolists\Components\ViewEntry::make('letter_preview')->hiddenLabel()->view('filament.company.rochi.letter-preview'),
                ]),
            Infolists\Components\Section::make('Barang yang dipesan')
                ->collapsed()
                ->schema([
                    Infolists\Components\ViewEntry::make('items')
                        ->hiddenLabel()
                        ->view('filament.company.rochi.document-items', ['withPrice' => true]),
                    Infolists\Components\Grid::make(['default' => 1, 'sm' => 4])->schema([
                        Infolists\Components\TextEntry::make('subtotal')->formatStateUsing($money),
                        Infolists\Components\TextEntry::make('discount_total')->label('Diskon')->formatStateUsing($money),
                        Infolists\Components\TextEntry::make('tax_total')->label(static fn (PurchaseOrder $record) => 'PPN ' . (float) $record->tax_rate . '%')->formatStateUsing($money),
                        Infolists\Components\TextEntry::make('total')->formatStateUsing($money)->weight('bold')->size('lg'),
                    ]),
                ]),
            Infolists\Components\Section::make('Catatan')
                ->visible(static fn (PurchaseOrder $record) => filled($record->notes))
                ->schema([
                    Infolists\Components\TextEntry::make('notes')->hiddenLabel(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('Nomor')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('vendor.name')->label('Pemasok')->searchable()->sortable()->placeholder('Belum diisi'),
                Tables\Columns\TextColumn::make('expected_date')
                    ->label('Tiba')
                    ->date('j M Y')
                    ->sortable()
                    ->placeholder('Belum diisi')
                    ->color(static fn (PurchaseOrder $record) => self::isLate($record) ? 'danger' : null)
                    ->description(static fn (PurchaseOrder $record) => self::isLate($record) ? 'Terlambat' : null),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('total')
                    ->formatStateUsing(static fn (int $state, PurchaseOrder $record) => CurrencyConverter::formatCentsToMoney($state, $record->currency_code))
                    ->sortable()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('date')->label('Tanggal PO')->date('j M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('project.name')->label('Proyek')->placeholder('Tidak terkait')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PurchaseOrderStatus::class),
                Tables\Filters\SelectFilter::make('vendor')->label('Pemasok')->relationship('vendor', 'name')->searchable()->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->emptyStateHeading('Belum ada purchase order')
            ->emptyStateDescription('Buat PO pertama untuk memesan barang ke pemasok.');
    }

    private static function isLate(PurchaseOrder $record): bool
    {
        return $record->status === PurchaseOrderStatus::Sent
            && $record->expected_date
            && $record->expected_date->toDateString() < company_today()->toDateString();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseOrders::route('/'),
            'create' => Pages\CreatePurchaseOrder::route('/create'),
            'view' => Pages\ViewPurchaseOrder::route('/{record}'),
            'edit' => Pages\EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
