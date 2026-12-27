<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages;
use App\Models\Common\Offering;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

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
                    Forms\Components\Select::make('vendor_id')
                        ->label('Pemasok')
                        ->relationship('vendor', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('number')
                        ->label('Nomor PO')
                        ->default(static fn () => PurchaseOrder::nextNumber(auth()->user()->current_company_id))
                        ->required()
                        ->maxLength(50)
                        ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', auth()->user()->current_company_id)),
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
                            Forms\Components\Select::make('offering_id')
                                ->label('Dari katalog')
                                ->relationship('offering', 'name')
                                ->searchable()
                                ->preload()
                                ->live()
                                ->afterStateUpdated(static function (Forms\Set $set, ?string $state) {
                                    if ($offering = Offering::find($state)) {
                                        $set('description', $offering->name);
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
                ]),
            Forms\Components\Section::make('Catatan')
                ->schema([
                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan untuk pemasok')
                        ->rows(3)
                        ->maxLength(2000),
                ]),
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
                        ->url(static fn (PurchaseOrder $record) => $record->project_id ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                    Infolists\Components\TextEntry::make('delivery_address')->label('Alamat pengiriman')->placeholder('Belum diisi')->columnSpan(['sm' => 2]),
                ]),
            Infolists\Components\Section::make('Barang yang dipesan')
                ->schema([
                    Infolists\Components\ViewEntry::make('items')
                        ->hiddenLabel()
                        ->view('filament.company.rochi.document-items', ['withPrice' => true]),
                    Infolists\Components\Grid::make(['default' => 1, 'sm' => 3])->schema([
                        Infolists\Components\TextEntry::make('subtotal')->formatStateUsing($money),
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
