<?php

namespace App\Filament\Company\Resources\Sales;

use App\Filament\Company\Resources\Sales\ClientResource\Pages;
use App\Filament\Exports\Common\ClientExporter;
use App\Filament\Forms\Components\AddressFields;
use App\Filament\Forms\Components\CreateCurrencySelect;
use App\Filament\Forms\Components\CustomSection;
use App\Filament\Forms\Components\PhoneBuilder;
use App\Filament\Tables\Columns;
use App\Models\Common\Address;
use App\Models\Common\Client;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static ?string $slug = 'dokumen/klien';

    protected static ?string $modelLabel = 'klien';

    protected static ?string $pluralModelLabel = 'Klien';

    protected static ?string $navigationLabel = 'Klien';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi umum')
                    ->schema([
                        Forms\Components\Group::make()
                            ->columns()
                            ->schema([
                                Forms\Components\TextInput::make('name')
                                    ->label('Nama klien')
                                    ->required()
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('account_number')->label('Nomor akun')
                                    ->maxLength(255)
                                    ->columnStart(1),
                                Forms\Components\TextInput::make('website')->label('Situs web')
                                    ->maxLength(255),
                                Forms\Components\Textarea::make('notes')->label('Catatan')
                                    ->columnSpanFull(),
                            ]),
                        CustomSection::make('Kontak utama')
                            ->relationship('primaryContact')
                            ->saveRelationshipsUsing(null)
                            ->saveRelationshipsBeforeChildrenUsing(null)
                            ->dehydrated(true)
                            ->contained(false)
                            ->schema([
                                Forms\Components\Hidden::make('is_primary')
                                    ->default(true),
                                Forms\Components\TextInput::make('first_name')
                                    ->label('Nama depan')
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('last_name')
                                    ->label('Nama belakang')
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('email')
                                    ->label('Email')
                                    ->email()
                                    ->columnSpanFull()
                                    ->maxLength(255),
                                PhoneBuilder::make('phones')->label('Nomor telepon')
                                    ->hiddenLabel()
                                    ->blockLabels(false)
                                    ->default([
                                        ['type' => 'primary'],
                                    ])
                                    ->columnSpanFull()
                                    ->blocks([
                                        Forms\Components\Builder\Block::make('primary')
                                            ->schema([
                                                Forms\Components\TextInput::make('number')
                                                    ->label('Telepon')
                                                    ->maxLength(15),
                                            ])->maxItems(1),
                                        Forms\Components\Builder\Block::make('mobile')
                                            ->schema([
                                                Forms\Components\TextInput::make('number')
                                                    ->label('Ponsel')
                                                    ->maxLength(15),
                                            ])->maxItems(1),
                                        Forms\Components\Builder\Block::make('toll_free')
                                            ->schema([
                                                Forms\Components\TextInput::make('number')
                                                    ->label('Bebas pulsa')
                                                    ->maxLength(15),
                                            ])->maxItems(1),
                                        Forms\Components\Builder\Block::make('fax')
                                            ->schema([
                                                Forms\Components\TextInput::make('number')
                                                    ->label('Faks')
                                                    ->live()
                                                    ->maxLength(15),
                                            ])->maxItems(1),
                                    ])
                                    ->deletable(fn (PhoneBuilder $builder) => $builder->getItemsCount() > 1)
                                    ->reorderable(false)
                                    ->blockNumbers(false)
                                    ->addActionLabel('Tambah telepon'),
                            ])->columns(),
                        Forms\Components\Repeater::make('secondaryContacts')->label('Kontak lain')
                            ->relationship()
                            ->saveRelationshipsUsing(null)
                            ->saveRelationshipsBeforeChildrenUsing(null)
                            ->dehydrated(true)
                            ->hiddenLabel()
                            ->extraAttributes([
                                'class' => 'uncontained',
                            ])
                            ->columns()
                            ->defaultItems(0)
                            ->maxItems(3)
                            ->itemLabel(function (Forms\Components\Repeater $component, array $state): ?string {
                                if ($component->getItemsCount() === 1) {
                                    return 'Kontak lain';
                                }

                                $firstName = $state['first_name'] ?? null;
                                $lastName = $state['last_name'] ?? null;

                                if ($firstName && $lastName) {
                                    return "{$firstName} {$lastName}";
                                }

                                if ($firstName) {
                                    return $firstName;
                                }

                                return 'Kontak lain';
                            })
                            ->addActionLabel('Tambah kontak')
                            ->schema([
                                Forms\Components\TextInput::make('first_name')
                                    ->label('Nama depan')
                                    ->live(onBlur: true)
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('last_name')
                                    ->label('Nama belakang')
                                    ->live(onBlur: true)
                                    ->maxLength(255),
                                Forms\Components\TextInput::make('email')
                                    ->label('Email')
                                    ->email()
                                    ->maxLength(255),
                                PhoneBuilder::make('phones')->label('Nomor telepon')
                                    ->hiddenLabel()
                                    ->blockLabels(false)
                                    ->default([
                                        ['type' => 'primary'],
                                    ])
                                    ->blocks([
                                        Forms\Components\Builder\Block::make('primary')
                                            ->schema([
                                                Forms\Components\TextInput::make('number')
                                                    ->label('Telepon')
                                                    ->maxLength(255),
                                            ])->maxItems(1),
                                    ])
                                    ->addable(false)
                                    ->deletable(false)
                                    ->reorderable(false)
                                    ->blockNumbers(false),
                            ]),
                    ])->columns(1),
                Forms\Components\Section::make('Penagihan')
                    ->schema([
                        CreateCurrencySelect::make('currency_code')
                            ->softRequired(),
                        CustomSection::make('Alamat penagihan')
                            ->relationship('billingAddress')
                            ->saveRelationshipsUsing(null)
                            ->saveRelationshipsBeforeChildrenUsing(null)
                            ->dehydrated(true)
                            ->contained(false)
                            ->schema([
                                Forms\Components\Hidden::make('type')
                                    ->default('billing'),
                                AddressFields::make(),
                            ])->columns(),
                    ])
                    ->columns(1),
                Forms\Components\Section::make('Pengiriman')
                    ->relationship('shippingAddress')
                    ->saveRelationshipsUsing(null)
                    ->saveRelationshipsBeforeChildrenUsing(null)
                    ->dehydrated(true)
                    ->schema([
                        Forms\Components\Hidden::make('type')
                            ->default('shipping'),
                        Forms\Components\TextInput::make('recipient')
                            ->label('Penerima')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('phone')
                            ->label('Telepon')
                            ->maxLength(255),
                        CustomSection::make('Alamat pengiriman')
                            ->contained(false)
                            ->schema([
                                Forms\Components\Checkbox::make('same_as_billing')
                                    ->label('Sama dengan alamat penagihan')
                                    ->live()
                                    ->afterStateHydrated(function (?Address $record, Forms\Components\Checkbox $component) {
                                        if (! $record || $record->parent_address_id) {
                                            return $component->state(true);
                                        }

                                        return $component->state(false);
                                    })
                                    ->afterStateUpdated(static function (Get $get, Set $set, $state) {
                                        if ($state) {
                                            return;
                                        }

                                        $billingAddress = $get('../billingAddress');

                                        $fieldsToSync = [
                                            'address_line_1',
                                            'address_line_2',
                                            'country_code',
                                            'state_id',
                                            'city',
                                            'postal_code',
                                        ];

                                        foreach ($fieldsToSync as $field) {
                                            $set($field, $billingAddress[$field]);
                                        }
                                    })
                                    ->columnSpanFull(),
                                AddressFields::make()
                                    ->visible(static fn (Get $get) => ! $get('same_as_billing')),
                                Forms\Components\Textarea::make('notes')
                                    ->label('Petunjuk pengiriman')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                            ])->columns(),
                    ])->columns(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Columns::id(),
                Tables\Columns\TextColumn::make('name')->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->description(static fn (Client $client) => $client->primaryContact?->full_name),
                Tables\Columns\TextColumn::make('primaryContact.email')
                    ->label('Email')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('primaryContact.phones')
                    ->label('Telepon')
                    ->toggleable()
                    ->state(static fn (Client $client) => $client->primaryContact?->first_available_phone),
                Tables\Columns\TextColumn::make('billingAddress.address_string')
                    ->label('Alamat penagihan')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->listWithLineBreaks(),
                Tables\Columns\TextColumn::make('balance')
                    ->label('Saldo')
                    ->getStateUsing(function (Client $client) {
                        return $client->invoices()
                            ->unpaid()
                            ->get()
                            ->sumMoneyInDefaultCurrency('amount_due');
                    })
                    ->coloredDescription(function (Client $client) {
                        $overdue = $client->invoices()
                            ->overdue()
                            ->get()
                            ->sumMoneyInDefaultCurrency('amount_due');

                        if ($overdue <= 0) {
                            return null;
                        }

                        $formattedOverdue = CurrencyConverter::formatCentsToMoney($overdue);

                        return "Overdue: {$formattedOverdue}";
                    })
                    ->sortable(query: function (Builder $query, string $direction) {
                        return $query
                            ->withSum(['invoices' => fn (Builder $query) => $query->unpaid()], 'amount_due')
                            ->orderBy('invoices_sum_amount_due', $direction);
                    })
                    ->currency(convert: false)
                    ->alignEnd(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Tables\Actions\ExportAction::make()
                    ->exporter(ClientExporter::class),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ActionGroup::make([
                        Tables\Actions\EditAction::make(),
                        Tables\Actions\ViewAction::make(),
                    ])->dropdown(false),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                //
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
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'view' => Pages\ViewClient::route('/{record}'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }
}
