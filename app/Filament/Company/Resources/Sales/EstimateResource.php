<?php

namespace App\Filament\Company\Resources\Sales;

use App\Enums\Accounting\AdjustmentCategory;
use App\Enums\Accounting\AdjustmentStatus;
use App\Enums\Accounting\AdjustmentType;
use App\Enums\Accounting\DocumentDiscountMethod;
use App\Enums\Accounting\DocumentType;
use App\Enums\Accounting\EstimateStatus;
use App\Filament\Company\Resources\Sales\ClientResource\RelationManagers\EstimatesRelationManager;
use App\Filament\Company\Resources\Sales\EstimateResource\Pages;
use App\Filament\Company\Resources\Sales\EstimateResource\Widgets;
use App\Filament\Exports\Accounting\EstimateExporter;
use App\Filament\Forms\Components\CreateAdjustmentSelect;
use App\Filament\Forms\Components\CreateClientSelect;
use App\Filament\Forms\Components\CreateCurrencySelect;
use App\Filament\Forms\Components\CreateOfferingSelect;
use App\Filament\Forms\Components\CustomTableRepeater;
use App\Filament\Forms\Components\DocumentTotals;
use App\Filament\Forms\Components\LetterNote;
use App\Filament\Forms\Components\LetterNumberInput;
use App\Filament\Forms\Components\LetterSignatory;
use App\Filament\Tables\Actions\ReplicateBulkAction;
use App\Filament\Tables\Columns;
use App\Filament\Tables\Filters\DateRangeFilter;
use App\Models\Accounting\Adjustment;
use App\Models\Accounting\DocumentLineItem;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Services\Rochi\LetterText;
use App\Services\Rochi\QuotationTax;
use App\Utilities\Currency\CurrencyAccessor;
use App\Utilities\Currency\CurrencyConverter;
use App\Utilities\RateCalculator;
use Awcodes\TableRepeater\Header;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\Tables\Table;
use Guava\FilamentClusters\Forms\Cluster;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class EstimateResource extends Resource
{
    private const VALIDITY_DAYS = [7, 14, 21, 30, 45, 60];

    protected static ?string $model = Estimate::class;

    protected static ?string $modelLabel = 'penawaran';

    protected static ?string $pluralModelLabel = 'Penawaran';

    protected static ?string $navigationLabel = 'Penawaran';

    public static function form(Form $form): Form
    {
        $company = Auth::user()->currentCompany;

        $settings = $company->defaultEstimate;

        return $form
            ->schema([
                Forms\Components\Section::make('Isi penawaran')
                    ->schema([
                        Forms\Components\Split::make([
                            Forms\Components\Group::make([
                                CreateClientSelect::make('client_id')
                                    ->label('Klien')
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                                        if (! $state) {
                                            return;
                                        }

                                        $currencyCode = Client::find($state)?->currency_code;

                                        if ($currencyCode) {
                                            $set('currency_code', $currencyCode);
                                        }
                                    }),
                                Forms\Components\TextInput::make('attention')
                                    ->label('Ditujukan kepada')
                                    ->placeholder('Nama PIC atau bagian')
                                    ->maxLength(120),
                                Forms\Components\TextInput::make('subject')
                                    ->label('Perihal')
                                    ->default(LetterText::SUBJECT)
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('letter.attachment')
                                    ->label('Lampiran')
                                    ->datalist(['1 (Satu) Berkas', 'Brosur', '-'])
                                    ->default('-')
                                    ->maxLength(120),
                                CreateCurrencySelect::make('currency_code'),
                            ]),
                            Forms\Components\Group::make([
                                LetterNumberInput::make('estimate_number')
                                    ->label('Nomor penawaran'),
                                Forms\Components\TextInput::make('reference_number')
                                    ->label('Nomor referensi'),
                                Cluster::make([
                                    Forms\Components\DatePicker::make('date')
                                        ->label('Tanggal penawaran')
                                        ->live()
                                        ->default(company_today()->toDateString())
                                        ->columnSpan(2)
                                        ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                                            $date = Carbon::parse($state)->toDateString();
                                            $expirationDate = Carbon::parse($get('expiration_date'))->toDateString();

                                            if ($date && $expirationDate && $date > $expirationDate) {
                                                $set('expiration_date', $date);
                                            }

                                            $days = (int) $get('validity_days');

                                            if ($date && $days > 0) {
                                                $set('expiration_date', Carbon::parse($date)->addDays($days)->toDateString());
                                            }
                                        }),
                                    Forms\Components\Select::make('validity_days')
                                        ->label('Berlaku selama')
                                        ->options(collect(self::VALIDITY_DAYS)->mapWithKeys(static fn (int $days) => [$days => "{$days} hari"])->put('custom', 'Atur sendiri')->all())
                                        ->selectablePlaceholder(false)
                                        ->default(self::VALIDITY_DAYS[1])
                                        ->dehydrated(false)
                                        ->live()
                                        ->afterStateHydrated(static function (Forms\Components\Select $component, ?Estimate $record) {
                                            if ($record?->date && $record->expiration_date) {
                                                $days = (int) $record->date->diffInDays($record->expiration_date);
                                                $component->state(in_array($days, self::VALIDITY_DAYS, true) ? $days : 'custom');
                                            }
                                        })
                                        ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                                            if ((int) $state > 0 && $get('date')) {
                                                $set('expiration_date', Carbon::parse($get('date'))->addDays((int) $state)->toDateString());
                                            }
                                        }),
                                ])
                                    ->label('Tanggal penawaran')
                                    ->columns(3),
                                Forms\Components\DatePicker::make('expiration_date')
                                    ->label('Berlaku sampai')
                                    ->default(static fn () => company_today()->addDays(self::VALIDITY_DAYS[1])->toDateString())
                                    ->minDate(static function (Forms\Get $get) {
                                        return Carbon::parse($get('date'))->toDateString() ?? company_today()->toDateString();
                                    })
                                    ->live()
                                    ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state) {
                                        if (! $state) {
                                            return;
                                        }

                                        $date = $get('date');
                                        $days = $date ? (int) Carbon::parse($date)->diffInDays(Carbon::parse($state)) : 0;
                                        $set('validity_days', in_array($days, self::VALIDITY_DAYS, true) ? $days : 'custom');
                                    }),
                                Forms\Components\Select::make('discount_method')
                                    ->label('Cara diskon')
                                    ->options(DocumentDiscountMethod::class)
                                    ->softRequired()
                                    ->default($settings->discount_method)
                                    ->afterStateUpdated(function ($state, Forms\Set $set) {
                                        $discountMethod = DocumentDiscountMethod::parse($state);

                                        if ($discountMethod->isPerDocument()) {
                                            $set('lineItems.*.salesDiscounts', []);
                                        }
                                    })
                                    ->live(),
                            ])->grow(true),
                        ])->from('md'),
                        CustomTableRepeater::make('lineItems')
                            ->hiddenLabel()
                            ->relationship()
                            ->mutateRelationshipDataBeforeFillUsing(static function (array $data): array {
                                ['name' => $name, 'detail' => $detail] = (new DocumentLineItem($data))->letterText();

                                return [...$data, 'name' => $name, 'description' => $detail];
                            })
                            ->saveRelationshipsUsing(null)
                            ->dehydrated(true)
                            ->reorderable()
                            ->orderColumn('line_number')
                            ->reorderAtStart()
                            ->cloneable()
                            ->addActionLabel('Tambah barang atau jasa')
                            ->headers(function (Forms\Get $get) use ($settings) {
                                $hasDiscounts = DocumentDiscountMethod::parse($get('discount_method'))->isPerLineItem();

                                $headers = [
                                    Header::make($settings->resolveColumnLabel('item_name', 'Barang atau jasa'))
                                        ->width('37%'),
                                    Header::make($settings->resolveColumnLabel('unit_name', 'Jumlah'))
                                        ->width('10%'),
                                    Header::make($settings->resolveColumnLabel('price_name', 'Harga'))
                                        ->width('18%'),
                                ];

                                if ($hasDiscounts) {
                                    $headers[] = Header::make('Pajak dan diskon')->width('17%');
                                } else {
                                    $headers[] = Header::make('Pajak')->width('17%');
                                }

                                $headers[] = Header::make($settings->resolveColumnLabel('amount_name', 'Jumlah harga'))
                                    ->width('18%')
                                    ->align('right');

                                return $headers;
                            })
                            ->schema([
                                Forms\Components\Group::make([
                                    CreateOfferingSelect::make('offering_id')
                                        ->label('Barang atau jasa')
                                        ->hiddenLabel()
                                        ->placeholder('Dari katalog')
                                        ->live()
                                        ->inlineSuffix()
                                        ->sellable()
                                        ->afterStateUpdated(function (Forms\Set $set, Forms\Get $get, $state, ?DocumentLineItem $record) {
                                            $offeringId = $state;
                                            $discountMethod = DocumentDiscountMethod::parse($get('../../discount_method'));
                                            $isPerLineItem = $discountMethod->isPerLineItem();

                                            $existingTaxIds = [];
                                            $existingDiscountIds = [];

                                            if ($record) {
                                                $existingTaxIds = $record->salesTaxes()->pluck('adjustments.id')->toArray();
                                                if ($isPerLineItem) {
                                                    $existingDiscountIds = $record->salesDiscounts()->pluck('adjustments.id')->toArray();
                                                }
                                            }

                                            $with = [
                                                'salesTaxes' => static function ($query) use ($existingTaxIds) {
                                                    $query->where(static function ($query) use ($existingTaxIds) {
                                                        $query->where('status', AdjustmentStatus::Active)
                                                            ->orWhereIn('adjustments.id', $existingTaxIds);
                                                    });
                                                },
                                            ];

                                            if ($isPerLineItem) {
                                                $with['salesDiscounts'] = static function ($query) use ($existingDiscountIds) {
                                                    $query->where(static function ($query) use ($existingDiscountIds) {
                                                        $query->where('status', AdjustmentStatus::Active)
                                                            ->orWhereIn('adjustments.id', $existingDiscountIds);
                                                    });
                                                };
                                            }

                                            $offeringRecord = Offering::with($with)->find($offeringId);

                                            if (! $offeringRecord) {
                                                return;
                                            }

                                            $unitPrice = CurrencyConverter::convertCentsToFormatSimple($offeringRecord->price, CurrencyAccessor::getFormCurrency());

                                            $summary = $offeringRecord->summary();
                                            $set('name', $offeringRecord->name);
                                            $set('description', $summary === $offeringRecord->name ? null : $summary);
                                            $set('unit', $offeringRecord->unit);
                                            $set('unit_price', $unitPrice);
                                            $set('salesTaxes', $offeringRecord->salesTaxes->pluck('id')->toArray() ?: QuotationTax::ids());

                                            if ($isPerLineItem) {
                                                $set('salesDiscounts', $offeringRecord->salesDiscounts->pluck('id')->toArray());
                                            }
                                        }),
                                    Forms\Components\TextInput::make('name')
                                        ->label('Nama barang atau jasa')
                                        ->hiddenLabel()
                                        ->placeholder('Nama barang atau jasa')
                                        ->maxLength(255)
                                        ->required()
                                        ->validationMessages(['required' => 'Pilih barang dari katalog atau tulis namanya di sini.']),
                                    Forms\Components\Textarea::make('description')
                                        ->rows(2)
                                        ->autosize()
                                        ->label('Spesifikasi')
                                        ->placeholder('Spesifikasi, merek, atau tipe')
                                        ->maxLength(2000)
                                        ->hiddenLabel(),
                                ])->columnSpan(1),
                                Forms\Components\Group::make([
                                    Forms\Components\TextInput::make('quantity')
                                        ->label('Jumlah')
                                        ->hiddenLabel()
                                        ->required()
                                        ->numeric()
                                        ->live()
                                        ->maxValue(9999999999.99)
                                        ->default(1),
                                    Forms\Components\TextInput::make('unit')
                                        ->label('Satuan')
                                        ->hiddenLabel()
                                        ->placeholder('Satuan')
                                        ->maxLength(30),
                                ])->columnSpan(1),
                                Forms\Components\TextInput::make('unit_price')
                                    ->label('Harga satuan')
                                    ->hiddenLabel()
                                    ->money(useAffix: false)
                                    ->live()
                                    ->default(0),
                                Forms\Components\Group::make([
                                    CreateAdjustmentSelect::make('salesTaxes')
                                        ->label('Pajak')
                                        ->hiddenLabel()
                                        ->placeholder('Pajak')
                                        ->default(static fn () => QuotationTax::ids())
                                        ->category(AdjustmentCategory::Tax)
                                        ->type(AdjustmentType::Sales)
                                        ->adjustmentsRelationship('salesTaxes')
                                        ->saveRelationshipsUsing(null)
                                        ->dehydrated(true)
                                        ->inlineSuffix()
                                        ->preload()
                                        ->multiple()
                                        ->live()
                                        ->searchable(),
                                    CreateAdjustmentSelect::make('salesDiscounts')
                                        ->label('Diskon')
                                        ->hiddenLabel()
                                        ->placeholder('Diskon')
                                        ->category(AdjustmentCategory::Discount)
                                        ->type(AdjustmentType::Sales)
                                        ->adjustmentsRelationship('salesDiscounts')
                                        ->saveRelationshipsUsing(null)
                                        ->dehydrated(true)
                                        ->inlineSuffix()
                                        ->multiple()
                                        ->live()
                                        ->hidden(function (Forms\Get $get) {
                                            $discountMethod = DocumentDiscountMethod::parse($get('../../discount_method'));

                                            return $discountMethod->isPerDocument();
                                        })
                                        ->searchable(),
                                ])->columnSpan(1),
                                Forms\Components\Placeholder::make('total')
                                    ->hiddenLabel()
                                    ->extraAttributes(['class' => 'text-left sm:text-right'])
                                    ->content(function (Forms\Get $get) {
                                        $quantity = max((float) ($get('quantity') ?? 0), 0);
                                        $unitPrice = CurrencyConverter::isValidAmount($get('unit_price'), CurrencyAccessor::getFormCurrency())
                                            ? CurrencyConverter::convertToFloat($get('unit_price'), CurrencyAccessor::getFormCurrency())
                                            : 0;
                                        $salesTaxes = $get('salesTaxes') ?? [];
                                        $salesDiscounts = $get('salesDiscounts') ?? [];
                                        $currencyCode = $get('../../currency_code') ?? CurrencyAccessor::getDefaultCurrency();

                                        $subtotal = $quantity * $unitPrice;

                                        $subtotalInCents = CurrencyConverter::convertToCents($subtotal, $currencyCode);

                                        $discountAmountInCents = Adjustment::whereIn('id', $salesDiscounts)
                                            ->get()
                                            ->sum(function (Adjustment $adjustment) use ($subtotalInCents) {
                                                if ($adjustment->computation->isPercentage()) {
                                                    return RateCalculator::calculatePercentage($subtotalInCents, $adjustment->getRawOriginal('rate'));
                                                } else {
                                                    return $adjustment->getRawOriginal('rate');
                                                }
                                            });

                                        $taxableInCents = max($subtotalInCents - $discountAmountInCents, 0);

                                        $taxAmountInCents = Adjustment::whereIn('id', $salesTaxes)
                                            ->get()
                                            ->sum(function (Adjustment $adjustment) use ($taxableInCents) {
                                                if ($adjustment->computation->isPercentage()) {
                                                    return RateCalculator::calculatePercentage($taxableInCents, $adjustment->getRawOriginal('rate'));
                                                } else {
                                                    return $adjustment->getRawOriginal('rate');
                                                }
                                            });

                                        // Final total
                                        $totalInCents = $subtotalInCents + ($taxAmountInCents - $discountAmountInCents);

                                        return CurrencyConverter::formatCentsToMoney($totalInCents, $currencyCode);
                                    }),
                            ]),
                        DocumentTotals::make()
                            ->type(DocumentType::Estimate),
                        Forms\Components\Fieldset::make('Catatan di surat')
                            ->schema([
                                ...array_map(LetterNote::make(...), array_keys(LetterText::NOTE_LABELS)),
                            ]),
                        Forms\Components\Textarea::make('terms')
                            ->label('Syarat tambahan')
                            ->default($settings->terms)
                            ->columnSpanFull(),
                        Forms\Components\Fieldset::make('Penanda tangan')
                            ->schema(LetterSignatory::fields(['quotation' => 'Penanda tangan'])),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expiration_date')
            ->columns([
                Columns::id(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->searchable(),
                Tables\Columns\TextColumn::make('expiration_date')
                    ->label('Berlaku sampai')
                    ->asRelativeDay()
                    ->sortable(),
                Tables\Columns\TextColumn::make('date')
                    ->label('Tanggal')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('estimate_number')
                    ->label('Nomor')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien')
                    ->sortable()
                    ->searchable()
                    ->hiddenOn(EstimatesRelationManager::class),
                Tables\Columns\TextColumn::make('total')
                    ->currencyWithConversion(static fn (Estimate $record) => $record->currency_code)
                    ->sortable()
                    ->alignEnd(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('client')
                    ->label('Klien')
                    ->relationship('client', 'name')
                    ->searchable()
                    ->preload()
                    ->hiddenOn(EstimatesRelationManager::class),
                Tables\Filters\SelectFilter::make('status')
                    ->options(EstimateStatus::class)
                    ->native(false),
                DateRangeFilter::make('date')
                    ->fromLabel('Dari tanggal')
                    ->untilLabel('Sampai tanggal')
                    ->indicatorLabel('Tanggal'),
                DateRangeFilter::make('expiration_date')
                    ->fromLabel('Berlaku dari')
                    ->untilLabel('Berlaku sampai')
                    ->indicatorLabel('Berlaku'),
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->exporter(EstimateExporter::class),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ActionGroup::make([
                        Tables\Actions\EditAction::make()
                            ->url(static fn (Estimate $record) => Pages\EditEstimate::getUrl(['record' => $record])),
                        Tables\Actions\ViewAction::make()
                            ->url(static fn (Estimate $record) => Pages\ViewEstimate::getUrl(['record' => $record])),
                        Estimate::getReplicateAction(Tables\Actions\ReplicateAction::class),
                        Estimate::getApproveDraftAction(Tables\Actions\Action::class),
                        Estimate::getMarkAsSentAction(Tables\Actions\Action::class),
                        Estimate::getMarkAsAcceptedAction(Tables\Actions\Action::class),
                        Estimate::getMarkAsDeclinedAction(Tables\Actions\Action::class),
                        Estimate::getConvertToInvoiceAction(Tables\Actions\Action::class),
                    ])->dropdown(false),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    ReplicateBulkAction::make()
                        ->label('Duplikat')
                        ->modalWidth(MaxWidth::Large)
                        ->modalDescription('Isi barang dan harganya ikut disalin.')
                        ->successNotificationTitle('Penawaran diduplikat')
                        ->failureNotificationTitle('Penawaran gagal diduplikat')
                        ->databaseTransaction()
                        ->deselectRecordsAfterCompletion()
                        ->excludeAttributes([
                            'estimate_number',
                            'date',
                            'expiration_date',
                            'approved_at',
                            'accepted_at',
                            'converted_at',
                            'declined_at',
                            'last_sent_at',
                            'last_viewed_at',
                            'status',
                            'created_by',
                            'updated_by',
                            'created_at',
                            'updated_at',
                        ])
                        ->beforeReplicaSaved(function (Estimate $replica) {
                            $replica->status = EstimateStatus::Draft;
                            $replica->estimate_number = Estimate::getNextDocumentNumber();
                            $replica->date = company_today();
                            $replica->expiration_date = company_today()->addDays($replica->company->defaultInvoice->payment_terms->getDays());
                        })
                        ->withReplicatedRelationships(['lineItems'])
                        ->withExcludedRelationshipAttributes('lineItems', [
                            'subtotal',
                            'total',
                            'created_by',
                            'updated_by',
                            'created_at',
                            'updated_at',
                        ]),
                    Tables\Actions\BulkAction::make('approveDrafts')
                        ->label('Siapkan untuk dikirim')
                        ->icon('heroicon-o-check-circle')
                        ->databaseTransaction()
                        ->successNotificationTitle('Penawaran siap dikirim')
                        ->failureNotificationTitle('Penawaran gagal disiapkan')
                        ->before(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $isInvalid = $records->contains(fn (Estimate $record) => ! $record->canBeApproved());

                            if ($isInvalid) {
                                Notification::make()
                                    ->title('Tidak bisa disiapkan')
                                    ->body('Hanya penawaran berstatus Draf yang bisa disiapkan. Periksa lagi pilihan Anda.')
                                    ->persistent()
                                    ->danger()
                                    ->send();

                                $action->cancel(true);
                            }
                        })
                        ->action(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $records->each(function (Estimate $record) {
                                $record->approveDraft();
                            });

                            $action->success();
                        }),
                    Tables\Actions\BulkAction::make('markAsSent')
                        ->label('Tandai terkirim')
                        ->icon('heroicon-o-paper-airplane')
                        ->databaseTransaction()
                        ->successNotificationTitle('Penawaran ditandai terkirim')
                        ->failureNotificationTitle('Penawaran gagal ditandai terkirim')
                        ->before(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $isInvalid = $records->contains(fn (Estimate $record) => ! $record->canBeMarkedAsSent());

                            if ($isInvalid) {
                                Notification::make()
                                    ->title('Tidak bisa ditandai terkirim')
                                    ->body('Ada penawaran yang sudah terkirim. Periksa lagi pilihan Anda.')
                                    ->persistent()
                                    ->danger()
                                    ->send();

                                $action->cancel(true);
                            }
                        })
                        ->action(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $records->each(function (Estimate $record) {
                                $record->markAsSent();
                            });

                            $action->success();
                        }),
                    Tables\Actions\BulkAction::make('markAsAccepted')
                        ->label('Tandai disetujui')
                        ->icon('heroicon-o-check-badge')
                        ->databaseTransaction()
                        ->successNotificationTitle('Penawaran ditandai disetujui')
                        ->failureNotificationTitle('Penawaran gagal ditandai disetujui')
                        ->before(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $isInvalid = $records->contains(fn (Estimate $record) => ! $record->canBeMarkedAsAccepted());

                            if ($isInvalid) {
                                Notification::make()
                                    ->title('Tidak bisa ditandai disetujui')
                                    ->body('Hanya penawaran terkirim yang belum dijawab klien yang bisa ditandai disetujui.')
                                    ->persistent()
                                    ->danger()
                                    ->send();

                                $action->cancel(true);
                            }
                        })
                        ->action(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $records->each(function (Estimate $record) {
                                $record->markAsAccepted();
                            });

                            $action->success();
                        }),
                    Tables\Actions\BulkAction::make('markAsDeclined')
                        ->label('Tandai ditolak')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->databaseTransaction()
                        ->color('danger')
                        ->modalHeading('Tandai penawaran ditolak')
                        ->modalDescription('Status ditolak tidak bisa dibatalkan.')
                        ->successNotificationTitle('Penawaran ditandai ditolak')
                        ->failureNotificationTitle('Penawaran gagal ditandai ditolak')
                        ->before(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $isInvalid = $records->contains(fn (Estimate $record) => ! $record->canBeMarkedAsDeclined());

                            if ($isInvalid) {
                                Notification::make()
                                    ->title('Tidak bisa ditandai ditolak')
                                    ->body('Hanya penawaran terkirim yang belum dijawab klien yang bisa ditandai ditolak.')
                                    ->persistent()
                                    ->danger()
                                    ->send();

                                $action->cancel(true);
                            }
                        })
                        ->action(function (Collection $records, Tables\Actions\BulkAction $action) {
                            $records->each(function (Estimate $record) {
                                $record->markAsDeclined();
                            });

                            $action->success();
                        }),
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
            'index' => Pages\ListEstimates::route('/'),
            'create' => Pages\CreateEstimate::route('/create'),
            'view' => Pages\ViewEstimate::route('/{record}'),
            'edit' => Pages\EditEstimate::route('/{record}/edit'),
        ];
    }

    public static function getWidgets(): array
    {
        return [
            Widgets\EstimateOverview::class,
        ];
    }
}
