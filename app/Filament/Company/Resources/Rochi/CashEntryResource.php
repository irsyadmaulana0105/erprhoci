<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\CashType;
use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Resources\Rochi\CashEntryResource\Pages;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\ReimbursementService;
use App\Utilities\Currency\CurrencyAccessor;
use App\Utilities\Currency\CurrencyConverter;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class CashEntryResource extends Resource
{
    protected static ?string $model = CashEntry::class;

    protected static ?string $slug = 'opex-capex';

    protected static ?string $modelLabel = 'transaksi';

    protected static ?string $pluralModelLabel = 'Opex & capex';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Opex & capex';

    protected static ?string $recordTitleAttribute = 'description';

    public static function form(Form $form): Form
    {
        // Pengajuan karyawan hanya berubah lewat Setujui, Tolak, dan Sudah dibayar.
        $isRequest = static fn (?CashEntry $record) => $record?->requested_by !== null;

        return $form->columns(2)->schema([
            Forms\Components\Placeholder::make('locked')
                ->hiddenLabel()
                ->content('Ini pengajuan karyawan. Yang bisa diubah hanya kategori, proyek, dan catatan.')
                ->visible($isRequest)
                ->columnSpanFull(),
            Forms\Components\Radio::make('type')
                ->label('Jenis')
                ->disabled($isRequest)
                ->options(CashType::class)
                ->default(CashType::Operational->value)
                ->columns(['default' => 1, 'sm' => 2])
                ->live()
                ->afterStateUpdated(static function (mixed $state, Forms\Get $get, Forms\Set $set) {
                    if (self::type($state) === CashType::Salary && blank($get('description'))) {
                        $set('description', 'Gaji ' . company_today()->locale('id')->translatedFormat('F Y'));
                    }
                })
                ->required()
                ->columnSpanFull(),
            // Daftar PO hanya untuk yang boleh membuka Dokumen.
            Forms\Components\Select::make('purchase_order_id')
                ->label('Ambil dari PO')
                ->visible(static fn (Forms\Get $get) => self::type($get('type'))->canComeFromOrder() && AppAccess::allows(PortalApp::Documents))
                ->relationship('purchaseOrder', 'number', static fn (Builder $query) => $query
                    ->with('vendor')
                    ->where('currency_code', CurrencyAccessor::getDefaultCurrency())
                    ->whereIn('status', [PurchaseOrderStatus::Sent, PurchaseOrderStatus::Received])
                    ->latest('date'))
                ->getOptionLabelFromRecordUsing(static fn (PurchaseOrder $record) => trim("{$record->number} {$record->vendor?->name}"))
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(static fn (?string $state, Forms\Set $set, ?CashEntry $record) => self::fillFromOrder($state, $set, $record))
                ->helperText('Opsional. Nama, penerima, proyek, dan sisa nilai PO yang belum dicatat akan terisi.')
                ->columnSpanFull(),
            Forms\Components\TextInput::make('description')->label('Untuk apa')->disabled($isRequest)->required()->maxLength(255)->columnSpanFull(),
            self::amountField()->disabled($isRequest),
            Forms\Components\DatePicker::make('date')->label('Tanggal')->disabled($isRequest)->default(static fn () => company_today()->toDateString())->required(),
            Forms\Components\TextInput::make('category')
                ->label('Kategori')
                ->required()
                ->maxLength(100)
                ->datalist(static fn (Forms\Get $get) => self::categories(self::type($get('type'))))
                ->helperText('Pilih dari saran atau ketik kategori baru.'),
            Forms\Components\TextInput::make('paid_to')
                ->disabled($isRequest)
                ->label(static fn (Forms\Get $get) => self::type($get('type'))->personLabel())
                ->required(static fn (Forms\Get $get) => self::type($get('type'))->isForEmployee())
                ->datalist(static fn (Forms\Get $get) => self::people(self::type($get('type'))))
                ->maxLength(255),
            Forms\Components\Toggle::make('is_paid')
                ->label('Sudah diganti')
                ->disabled($isRequest)
                ->helperText('Selama belum diganti, jumlahnya tidak dihitung sebagai uang keluar.')
                ->default(false)
                ->visible(static fn (Forms\Get $get) => self::type($get('type')) === CashType::Reimbursement)
                ->columnSpanFull(),
            Forms\Components\Select::make('project_id')
                ->label('Untuk proyek')
                ->relationship('project', 'name')
                ->getOptionLabelFromRecordUsing(static fn (Project $record) => "{$record->number} {$record->name}")
                ->searchable(['number', 'name'])
                ->preload()
                ->columnSpanFull(),
            self::receiptField()->disabled($isRequest)->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $money = static fn (int | float | string | null $state) => Overview::money((int) $state);

        return $table
            ->description(static fn (HasTable $livewire) => self::totals($livewire->getFilteredTableQuery(), $money))
            ->modifyQueryUsing(static fn (Builder $query) => $query->with('project'))
            ->defaultSort('date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('description')->label('Untuk apa')->description(static fn (CashEntry $record) => $record->paid_to)->searchable(['description', 'paid_to'])->wrap()->weight('medium'),
                Tables\Columns\TextColumn::make('category')->label('Kategori')->description(static fn (CashEntry $record) => $record->type->getLabel())->searchable()->wrap(),
                Tables\Columns\TextColumn::make('project.name')->label('Proyek')->wrap(),
                self::receiptColumn(),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Jumlah')
                    ->formatStateUsing(static fn (CashEntry $record) => $money($record->signedAmount()))
                    ->color(static fn (CashEntry $record) => match (true) {
                        ! $record->is_paid => 'gray',
                        $record->type === CashType::Income => 'success',
                        default => null,
                    })
                    ->description(static fn (CashEntry $record) => $record->is_paid ? null : ($record->rejected_reason ? "Ditolak: {$record->rejected_reason}" : $record->paymentStatus()))
                    ->alignEnd()
                    ->sortable()
                    ->summarize(Tables\Columns\Summarizers\Summarizer::make('net')
                        ->label('Selisih')
                        ->using(static fn (QueryBuilder $query) => (int) $query->where('is_paid', true)->sum(DB::raw("case when type = '" . CashType::Income->value . "' then amount else -amount end")))
                        ->formatStateUsing($money)),
            ])
            ->groups([
                Tables\Grouping\Group::make('type')->label('Jenis'),
                Tables\Grouping\Group::make('category')->label('Kategori'),
                // Filament tidak menerima kelompok bernilai kosong, jadi yang tanpa proyek memakai kunci 0.
                Tables\Grouping\Group::make('project_id')
                    ->label('Proyek')
                    ->getKeyFromRecordUsing(static fn (CashEntry $record) => (string) ($record->project_id ?? 0))
                    ->getTitleFromRecordUsing(static fn (CashEntry $record) => $record->project?->name ?? 'Tanpa proyek')
                    ->scopeQueryByKeyUsing(static fn (Builder $query, string $key) => $query->where('project_id', $key === '0' ? null : $key))
                    ->groupQueryUsing(static fn (QueryBuilder $query) => $query->groupByRaw('coalesce(project_id, 0)')),
            ])
            ->filters([
                Tables\Filters\Filter::make('period')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari')->default(static fn () => company_today()->startOfMonth()->toDateString()),
                        Forms\Components\DatePicker::make('until')->label('Sampai')->default(static fn () => company_today()->endOfMonth()->toDateString()),
                    ])
                    ->query(static fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('date', '<=', $date)))
                    ->indicateUsing(static fn (array $data) => array_filter([
                        'from' => ($data['from'] ?? null) ? 'Dari ' . date('d/m/Y', strtotime($data['from'])) : null,
                        'until' => ($data['until'] ?? null) ? 'Sampai ' . date('d/m/Y', strtotime($data['until'])) : null,
                    ])),
                Tables\Filters\SelectFilter::make('project_id')->label('Proyek')->relationship('project', 'name')->searchable()->preload(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Setujui')
                    ->visible(static fn (CashEntry $record) => $record->needsApproval() && ReimbursementService::canDecide(auth()->user(), $record))
                    ->modalHeading(static fn (CashEntry $record) => "Setujui reimburse {$record->paid_to}")
                    ->modalDescription(static fn (CashEntry $record) => "{$record->description}. Diajukan {$money($record->amount)}.")
                    ->modalSubmitActionLabel('Setujui')
                    ->fillForm(static fn (CashEntry $record) => ['amount' => $record->amount])
                    ->form([
                        self::amountField()
                            ->label('Jumlah yang disetujui')
                            ->helperText('Boleh lebih kecil dari yang diajukan.')
                            ->rule(static fn (CashEntry $record) => static function (string $attribute, mixed $value, Closure $fail) use ($record) {
                                if (CurrencyConverter::convertToCents(rtrim((string) $value, '.,') ?: '0', CurrencyAccessor::getFormCurrency()) > $record->amount) {
                                    $fail('Tidak boleh lebih besar dari yang diajukan.');
                                }
                            }),
                    ])
                    ->action(static fn (CashEntry $record, array $data, ReimbursementService $service) => $service->approve(auth()->user(), $record, $data['amount'])),
                Tables\Actions\Action::make('markAsPaid')
                    ->label('Sudah dibayar')
                    ->icon('heroicon-m-check')
                    ->visible(static fn (CashEntry $record) => $record->isAwaitingPayment() && ! $record->needsApproval() && ReimbursementService::canDecide(auth()->user(), $record))
                    ->modalHeading(static fn (CashEntry $record) => "Bayar {$record->paid_to}")
                    ->modalDescription(static fn (CashEntry $record) => "{$money($record->amount)}" . ($record->bank_account ? " ke {$record->bank_account}" : '') . '. Tanggalnya diganti menjadi hari ini.')
                    ->modalSubmitActionLabel('Catat sudah dibayar')
                    ->form([
                        self::receiptField('transfer_proof')->label('Bukti transfer')->helperText('Opsional. Terlihat oleh yang mengajukan.'),
                    ])
                    ->action(static fn (CashEntry $record, array $data, ReimbursementService $service) => $service->pay(auth()->user(), $record, $data['transfer_proof'] ?? null)),
                Tables\Actions\Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->visible(static fn (CashEntry $record) => $record->requested_by !== null && $record->isAwaitingPayment() && ReimbursementService::canDecide(auth()->user(), $record))
                    ->modalHeading(static fn (CashEntry $record) => "Tolak reimburse {$record->paid_to}")
                    ->modalSubmitActionLabel('Tolak pengajuan')
                    ->form([
                        Forms\Components\TextInput::make('reason')->label('Alasan')->helperText('Terlihat oleh yang mengajukan.')->required()->maxLength(300),
                    ])
                    ->action(static fn (CashEntry $record, array $data, ReimbursementService $service) => $service->reject(auth()->user(), $record, $data['reason'])),
                self::kwitansiAction(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Belum ada transaksi pada rentang ini')
            ->emptyStateDescription('Tekan Catat transaksi, atau ubah tanggal di Filter.');
    }

    public static function amountField(): Forms\Components\TextInput
    {
        return Forms\Components\TextInput::make('amount')
            ->label('Jumlah')
            ->money()
            ->required()
            ->rule(static fn () => static function (string $attribute, mixed $value, Closure $fail) {
                if (CurrencyConverter::convertToCents(rtrim((string) $value, '.,') ?: '0', CurrencyAccessor::getFormCurrency()) <= 0) {
                    $fail('Jumlah harus lebih dari 0.');
                }
            });
    }

    public static function receiptField(string $name = 'receipt'): Forms\Components\FileUpload
    {
        return Forms\Components\FileUpload::make($name)
            ->label('Foto atau PDF bukti')
            ->disk('local')
            ->directory('bukti')
            ->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->maxSize(10240)
            ->openable();
    }

    public static function kwitansiAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('kwitansi')
            ->label('Kwitansi')
            ->visible(static fn (CashEntry $record) => $record->is_paid && $record->type === CashType::Reimbursement)
            ->url(static fn (CashEntry $record) => route('rochi.print.receipt', $record->id), shouldOpenInNewTab: true);
    }

    public static function receiptColumn(string $name = 'receipt', string $label = 'Bukti'): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(static fn () => 'Lihat')
            ->color('primary')
            ->url(static fn (CashEntry $record) => $record->{$name} ? Storage::disk('local')->temporaryUrl($record->{$name}, now()->addMinutes(30)) : null, shouldOpenInNewTab: true);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCashEntries::route('/'),
        ];
    }

    private static function fillFromOrder(?string $id, Forms\Set $set, ?CashEntry $expense): void
    {
        $order = $id ? PurchaseOrder::with('vendor')->find($id) : null;

        if (! $order) {
            return;
        }

        // PO bisa dibayar bertahap, jadi yang ditawarkan hanya sisanya.
        $recorded = (int) CashEntry::query()->where('purchase_order_id', $order->id)->when($expense, static fn (Builder $query) => $query->whereKeyNot($expense->id))->sum('amount');

        $set('description', "Pembayaran PO {$order->number}");
        $set('paid_to', $order->vendor?->name);
        $set('project_id', $order->project_id);
        $left = $order->total - $recorded;
        $set('amount', $left > 0 ? CurrencyConverter::convertCentsToFormatSimple($left, CurrencyAccessor::getFormCurrency()) : null);

        if ($left <= 0) {
            Notification::make()->warning()->title("PO {$order->number} sudah tercatat penuh")->body('Isi jumlahnya hanya kalau memang ada pembayaran tambahan.')->send();
        }
    }

    private static function type(mixed $state): CashType
    {
        return $state instanceof CashType ? $state : CashType::tryFrom((string) $state) ?? CashType::Operational;
    }

    private static function totals(Builder $query, Closure $money): HtmlString
    {
        $paid = $query->clone()->reorder()->where('is_paid', true)->toBase()->select('type', DB::raw('sum(amount) as total'))->groupBy('type')->pluck('total', 'type');
        $income = (int) $paid->pull(CashType::Income->value);
        $unpaid = (int) $query->clone()->awaitingPayment()->sum('amount');

        return new HtmlString(view('filament.company.rochi.cash-totals', [
            'totals' => array_filter([
                'Masuk' => $money($income),
                'Keluar' => $money($paid->sum()),
                'Selisih' => $money($income - $paid->sum()),
                'Reimburse belum diganti' => $unpaid ? $money($unpaid) : null,
            ]),
        ])->render());
    }

    /**
     * @return array<string>
     */
    private static function categories(CashType $type): array
    {
        return CashEntry::query()->where('type', $type)->distinct()->orderBy('category')->pluck('category')
            ->concat($type->suggestedCategories())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string>
     */
    private static function people(CashType $type): array
    {
        return CashEntry::query()->where('type', $type)->whereNotNull('paid_to')->distinct()->pluck('paid_to')
            ->concat($type->isForEmployee() ? Filament::getTenant()->allUsers()->pluck('name') : [])
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
