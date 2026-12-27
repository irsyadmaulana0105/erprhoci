<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\DeliveryNoteStatus;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages;
use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\Project;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class DeliveryNoteResource extends Resource
{
    protected static ?string $model = DeliveryNote::class;

    protected static ?string $slug = 'delivery-notes';

    protected static ?string $modelLabel = 'surat jalan';

    protected static ?string $pluralModelLabel = 'Surat jalan';

    protected static ?string $navigationLabel = 'Surat jalan';

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Tujuan')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('client_id')
                        ->label('Klien')
                        ->relationship('client', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->live()
                        ->afterStateUpdated(static function (Forms\Set $set, ?string $state) {
                            foreach (DeliveryNote::addressFor(Client::find($state)) as $field => $value) {
                                $set($field, $value);
                            }
                        }),
                    Forms\Components\TextInput::make('number')
                        ->label('Nomor surat jalan')
                        ->default(static fn () => DeliveryNote::nextNumber(auth()->user()->current_company_id))
                        ->required()
                        ->maxLength(50)
                        ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', auth()->user()->current_company_id)),
                    Forms\Components\TextInput::make('recipient_name')->label('Nama penerima')->required()->maxLength(255),
                    Forms\Components\TextInput::make('recipient_phone')->label('Telepon penerima')->tel()->maxLength(30),
                    Forms\Components\TextInput::make('department')->label('Departemen atau area')->maxLength(120),
                    Forms\Components\TextInput::make('client_po_number')->label('Nomor PO klien')->maxLength(60),
                    Forms\Components\Textarea::make('address')->label('Alamat kirim')->required()->rows(3)->maxLength(1000)->columnSpanFull(),
                ]),
            Forms\Components\Section::make('Pengiriman')
                ->columns(2)
                ->schema([
                    Forms\Components\DatePicker::make('date')
                        ->label('Tanggal kirim')
                        ->default(static fn () => company_today()->toDateString())
                        ->required(),
                    Forms\Components\Select::make('project_id')
                        ->label('Untuk proyek')
                        ->relationship('project', 'name')
                        ->getOptionLabelFromRecordUsing(static fn (Project $record) => "{$record->number} {$record->name}")
                        ->searchable(['number', 'name'])
                        ->preload(),
                    Forms\Components\TextInput::make('shipping_method')->label('Metode pengiriman')->placeholder('Misalnya armada sendiri atau ekspedisi')->maxLength(120),
                    Forms\Components\TextInput::make('driver_name')->label('Nama sopir atau ekspedisi')->maxLength(255),
                    Forms\Components\TextInput::make('vehicle_number')->label('Nomor kendaraan')->maxLength(20),
                ]),
            Forms\Components\Section::make('Barang yang dikirim')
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
                                ->columnSpan(['default' => 12, 'lg' => 4]),
                            Forms\Components\TextInput::make('code')->label('Kode atau part no.')->maxLength(60)->columnSpan(['default' => 12, 'lg' => 3]),
                            Forms\Components\TextInput::make('description')->label('Nama barang')->required()->maxLength(255)->columnSpan(['default' => 12, 'lg' => 5]),
                            Forms\Components\TextInput::make('quantity')->label('Jumlah')->numeric()->minValue(0.01)->maxValue(9999999999)->default(1)->required()->columnSpan(['default' => 6, 'lg' => 3]),
                            Forms\Components\TextInput::make('unit')->label('Satuan')->maxLength(30)->columnSpan(['default' => 6, 'lg' => 3]),
                            Forms\Components\TextInput::make('condition')->label('Keterangan atau kondisi')->placeholder('Misalnya baru, lengkap')->maxLength(255)->columnSpan(['default' => 12, 'lg' => 6]),
                        ]),
                    Forms\Components\Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Pengiriman')
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                ->schema([
                    Infolists\Components\TextEntry::make('client.name')->label('Klien')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('date')->label('Tanggal kirim')->date('j M Y'),
                    Infolists\Components\TextEntry::make('estimate.estimate_number')->label('Dari penawaran')->placeholder('Dibuat langsung'),
                    Infolists\Components\TextEntry::make('recipient_name')->label('Nama penerima')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('recipient_phone')->label('Telepon penerima')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('driver_name')->label('Nama sopir')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('vehicle_number')->label('Nomor kendaraan')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('address')->label('Alamat kirim')->placeholder('Belum diisi')->columnSpan(['sm' => 2]),
                    Infolists\Components\TextEntry::make('received_by')
                        ->label('Diterima oleh')
                        ->placeholder('Belum dikonfirmasi')
                        ->helperText(static fn (DeliveryNote $record) => $record->received_at?->timezone(company_now()->timezone)->translatedFormat('j M Y, H:i')),
                    Infolists\Components\TextEntry::make('project.name')
                        ->label('Untuk proyek')
                        ->placeholder('Tidak terkait proyek')
                        ->url(static fn (DeliveryNote $record) => $record->project_id ? ProjectResource::getUrl('view', ['record' => $record->project_id]) : null),
                ]),
            Infolists\Components\Section::make('Barang yang dikirim')
                ->schema([
                    Infolists\Components\ViewEntry::make('items')
                        ->hiddenLabel()
                        ->view('filament.company.rochi.document-items', ['withPrice' => false]),
                    Infolists\Components\TextEntry::make('notes')->label('Catatan')->visible(static fn (DeliveryNote $record) => filled($record->notes)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('Nomor')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('client.name')->label('Klien')->searchable()->sortable()->placeholder('Belum diisi'),
                Tables\Columns\TextColumn::make('date')->label('Tanggal kirim')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('received_by')->label('Diterima oleh')->placeholder('Belum dikonfirmasi'),
                Tables\Columns\TextColumn::make('driver_name')->label('Sopir')->placeholder('Belum diisi')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(DeliveryNoteStatus::class),
                Tables\Filters\SelectFilter::make('client')->label('Klien')->relationship('client', 'name')->searchable()->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->emptyStateHeading('Belum ada surat jalan')
            ->emptyStateDescription('Buat langsung di sini, atau dari penawaran yang sudah diterima klien.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeliveryNotes::route('/'),
            'create' => Pages\CreateDeliveryNote::route('/create'),
            'view' => Pages\ViewDeliveryNote::route('/{record}'),
            'edit' => Pages\EditDeliveryNote::route('/{record}/edit'),
        ];
    }
}
