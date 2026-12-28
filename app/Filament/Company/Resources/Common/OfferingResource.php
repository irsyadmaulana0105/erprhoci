<?php

namespace App\Filament\Company\Resources\Common;

use App\Enums\Accounting\AccountCategory;
use App\Enums\Accounting\AccountType;
use App\Enums\Accounting\AdjustmentCategory;
use App\Enums\Accounting\AdjustmentType;
use App\Enums\Common\OfferingType;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Company\Resources\Common\OfferingResource\Pages;
use App\Filament\Forms\Components\Banner;
use App\Filament\Forms\Components\CreateAccountSelect;
use App\Filament\Forms\Components\CreateAdjustmentSelect;
use App\Models\Common\Offering;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use JaOcero\RadioDeck\Forms\Components\RadioDeck;

class OfferingResource extends Resource
{
    protected static ?string $model = Offering::class;

    protected static ?string $slug = 'katalog-website';

    protected static ?string $modelLabel = 'barang atau jasa';

    protected static ?string $pluralModelLabel = 'Katalog';

    protected static ?string $navigationLabel = 'Katalog website';

    protected static ?string $navigationIcon = 'heroicon-o-square-3-stack-3d';

    /**
     * Hanya dipakai invoice dan tagihan di menu Keuangan. Barang dan jasa di dokumen diketik langsung.
     */
    public static function canAccess(): bool
    {
        return Users::canAccess();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Banner::make('inactiveAdjustments')
                    ->label('Inactive adjustments')
                    ->warning()
                    ->icon('heroicon-o-exclamation-triangle')
                    ->visible(fn (?Offering $record) => $record?->hasInactiveAdjustments())
                    ->columnSpanFull()
                    ->description(function (Offering $record) {
                        $inactiveAdjustments = collect();

                        foreach ($record->adjustments as $adjustment) {
                            if ($adjustment->isInactive() && $inactiveAdjustments->doesntContain($adjustment->name)) {
                                $inactiveAdjustments->push($adjustment->name);
                            }
                        }

                        $adjustmentsList = $inactiveAdjustments->map(static function ($name) {
                            return "<span class='font-medium'>{$name}</span>";
                        })->join(', ');

                        $output = "<p class='text-sm'>This offering contains inactive adjustments that need to be addressed: {$adjustmentsList}</p>";

                        return new HtmlString($output);
                    }),
                static::getGeneralSection(),
                static::getCatalogSection(),
                // Sellable Section
                static::getSellableSection(),
                // Purchasable Section
                static::getPurchasableSection(),
            ])->columns();
    }

    public static function getGeneralSection(bool $hasAttributeChoices = true): Forms\Components\Section
    {
        return Forms\Components\Section::make('Data barang atau jasa')
            ->schema([
                RadioDeck::make('type')
                    ->label('Jenis')
                    ->options(OfferingType::class)
                    ->default(OfferingType::Product)
                    ->icons(OfferingType::class)
                    ->color('primary')
                    ->columns()
                    ->required(),
                Forms\Components\TextInput::make('name')
                    ->label('Nama')
                    ->autofocus()
                    ->required()
                    ->columnStart(1)
                    ->maxLength(255),
                Forms\Components\TextInput::make('price')
                    ->label('Harga')
                    ->required()
                    ->money(),
                Forms\Components\TextInput::make('unit')
                    ->label('Satuan')
                    ->placeholder('unit, meter, paket')
                    ->maxLength(30),
                Forms\Components\Textarea::make('description')
                    ->label('Deskripsi')
                    ->columnSpan(2)
                    ->rows(3),
                Forms\Components\CheckboxList::make('attributes')
                    ->options([
                        'Sellable' => 'Dijual ke klien',
                        'Purchasable' => 'Dibeli dari pemasok',
                    ])
                    ->visible($hasAttributeChoices)
                    ->hiddenLabel()
                    ->required()
                    ->live()
                    ->bulkToggleable()
                    ->validationMessages([
                        'required' => 'Pilih minimal satu: dijual ke klien atau dibeli dari pemasok.',
                    ]),
            ])->columns();
    }

    public static function getCatalogSection(): Forms\Components\Section
    {
        return Forms\Components\Section::make('Tampilan di katalog publik')
            ->columns()
            ->schema([
                Forms\Components\Toggle::make('is_published')
                    ->label('Tampilkan di katalog publik')
                    ->default(false),
                Forms\Components\Toggle::make('show_price')
                    ->label('Tampilkan harga')
                    ->helperText('Jika dimatikan, pengunjung melihat tulisan "Harga sesuai permintaan".')
                    ->default(true),
                Forms\Components\TextInput::make('category')
                    ->label('Kategori')
                    ->datalist(static fn () => Offering::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all())
                    ->maxLength(100),
                Forms\Components\FileUpload::make('image')
                    ->label('Foto')
                    ->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(4096)
                    ->disk('public')
                    ->directory('catalog')
                    ->visibility('public')
                    ->imageResizeMode('contain')
                    ->imageResizeTargetWidth('1600')
                    ->imageResizeUpscale(false)
                    ->helperText('PNG, JPG, atau WebP, maksimal 4 MB.')
                    ->columnSpanFull(),
            ]);
    }

    public static function getSellableSection(): Forms\Components\Section
    {
        return Forms\Components\Section::make('Penjualan')
            ->schema([
                CreateAccountSelect::make('income_account_id')
                    ->label('Akun pendapatan')
                    ->category(AccountCategory::Revenue)
                    ->type(AccountType::OperatingRevenue)
                    ->visible(config('portal.show_accounting_menu'))
                    ->required()
                    ->validationMessages([
                        'required' => 'Akun pendapatan wajib diisi untuk barang yang dijual.',
                    ]),
                CreateAdjustmentSelect::make('salesTaxes')
                    ->label('Pajak penjualan')
                    ->category(AdjustmentCategory::Tax)
                    ->type(AdjustmentType::Sales)
                    ->multiple(),
                CreateAdjustmentSelect::make('salesDiscounts')
                    ->label('Diskon penjualan')
                    ->category(AdjustmentCategory::Discount)
                    ->type(AdjustmentType::Sales)
                    ->multiple(),
            ])
            ->columns()
            ->visible(static fn (Forms\Get $get) => in_array('Sellable', $get('attributes') ?? []));
    }

    public static function getPurchasableSection(): Forms\Components\Section
    {
        return Forms\Components\Section::make('Pembelian')
            ->schema([
                CreateAccountSelect::make('expense_account_id')
                    ->label('Akun biaya')
                    ->category(AccountCategory::Expense)
                    ->type(AccountType::OperatingExpense)
                    ->visible(config('portal.show_accounting_menu'))
                    ->required()
                    ->validationMessages([
                        'required' => 'Akun biaya wajib diisi untuk barang yang dibeli.',
                    ]),
                CreateAdjustmentSelect::make('purchaseTaxes')
                    ->label('Pajak pembelian')
                    ->category(AdjustmentCategory::Tax)
                    ->type(AdjustmentType::Purchase)
                    ->multiple(),
                CreateAdjustmentSelect::make('purchaseDiscounts')
                    ->label('Diskon pembelian')
                    ->category(AdjustmentCategory::Discount)
                    ->type(AdjustmentType::Purchase)
                    ->multiple(),
            ])
            ->columns()
            ->visible(static fn (Forms\Get $get) => in_array('Purchasable', $get('attributes') ?? []));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                $query->selectRaw("
                        *,
                        CONCAT_WS(' & ',
                            CASE WHEN sellable THEN 'Sellable' END,
                            CASE WHEN purchasable THEN 'Purchasable' END
                        ) AS attributes
                    ");
            })
            ->columns([
                Tables\Columns\ImageColumn::make('image')
                    ->label('Foto')
                    ->disk('public')
                    ->square()
                    ->placeholder('Belum ada'),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('category')
                    ->label('Kategori')
                    ->placeholder('Belum diisi')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_published')
                    ->label('Tampil di publik')
                    ->boolean(),
                Tables\Columns\TextColumn::make('price')
                    ->label('Harga')
                    ->currency()
                    ->sortable()
                    ->description(function (Offering $record) {
                        $adjustments = $record->adjustments()
                            ->pluck('name')
                            ->join(', ');

                        if (empty($adjustments)) {
                            return null;
                        }

                        $adjustmentsList = Str::of($adjustments)->limit(40);

                        return "+ {$adjustmentsList}";
                    }),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_published')
                    ->label('Tampil di publik'),
            ])
            ->emptyStateHeading('Katalog masih kosong')
            ->emptyStateDescription('Tambahkan barang atau jasa, lalu aktifkan yang ingin ditampilkan ke publik.')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Surat yang sudah dibuat tetap menyimpan nama barangnya.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOfferings::route('/'),
            'create' => Pages\CreateOffering::route('/create'),
            'edit' => Pages\EditOffering::route('/{record}/edit'),
        ];
    }
}
