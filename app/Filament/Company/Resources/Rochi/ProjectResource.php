<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Resources\Rochi\ProjectResource\Pages;
use App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers;
use App\Filament\Company\Resources\Rochi\ProjectResource\Widgets;
use App\Models\Rochi\Project;
use App\Services\Rochi\AppAccess;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $slug = 'proyek';

    protected static ?string $modelLabel = 'proyek';

    protected static ?string $pluralModelLabel = 'Proyek';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Tracking proyek';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data proyek')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->label('Nama proyek')->required()->maxLength(255),
                    Forms\Components\TextInput::make('number')
                        ->label('Nomor proyek')
                        ->default(static fn () => Project::nextNumber(auth()->user()->current_company_id))
                        ->required()
                        ->maxLength(50)
                        ->unique(ignoreRecord: true, modifyRuleUsing: static fn (Unique $rule) => $rule->where('company_id', auth()->user()->current_company_id)),
                    Forms\Components\Select::make('client_id')->label('Klien')->relationship('client', 'name')->searchable()->preload(),
                    Forms\Components\TextInput::make('location')->label('Lokasi')->maxLength(255),
                    Forms\Components\TextInput::make('contract_value')
                        ->label('Nilai kontrak')
                        ->money()
                        ->visible(static fn () => self::showsMoney())
                        ->helperText('Kalau proyek dibuat dari penawaran dan ini kosong, dipakai total penawarannya.')
                        ->columnSpanFull(),
                    Forms\Components\DatePicker::make('start_date')->label('Mulai')->default(static fn () => company_today()->toDateString())->required(),
                    Forms\Components\DatePicker::make('end_date')->label('Target selesai')->required()->afterOrEqual('start_date'),
                    Forms\Components\Select::make('status')->options(ProjectStatus::class)->default(ProjectStatus::Planned)->selectablePlaceholder(false)->required(),
                    Forms\Components\Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Keuangan proyek')
                ->visible(static fn () => self::showsMoney())
                ->columns(['default' => 2, 'xl' => 4])
                ->headerActions([
                    Infolists\Components\Actions\Action::make('cash')
                        ->label('Lihat transaksi')
                        ->link()
                        ->url(static fn (Project $record) => CashEntryResource::getUrl('index', ['tableFilters' => ['project_id' => ['value' => $record->id], 'period' => ['from' => '', 'until' => '']]])),
                ])
                ->schema([
                    self::moneyEntry('contract', 'Nilai kontrak')
                        ->placeholder('Belum diisi')
                        ->helperText(static fn (Project $record) => $record->contract_value === null && $record->contractValue() !== null ? 'Dari total penawaran' : null),
                    self::moneyEntry('received', 'Sudah diterima'),
                    self::moneyEntry('spent', 'Biaya keluar')
                        ->helperText(static fn (Project $record) => $record->finances()['unpaid'] ? 'Belum termasuk reimburse ' . Overview::money($record->finances()['unpaid']) : null),
                    self::moneyEntry('left', 'Sisa setelah biaya')
                        ->placeholder('Isi nilai kontrak dulu')
                        ->color(static fn (Project $record) => $record->finances()['left'] < 0 ? 'danger' : null)
                        ->helperText(static fn (Project $record) => $record->finances()['left'] < 0 ? 'Biaya melebihi nilai kontrak' : null),
                ]),
            Infolists\Components\Section::make('Jadwal')
                ->schema([
                    Infolists\Components\ViewEntry::make('gantt')->hiddenLabel()->view('filament.company.rochi.project-gantt'),
                ]),
            Infolists\Components\Section::make('Data proyek')
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                ->schema([
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('progress')->label('Progres')->state(static fn (Project $record) => $record->progress() . '%'),
                    Infolists\Components\TextEntry::make('start_date')->label('Mulai')->date('j M Y'),
                    Infolists\Components\TextEntry::make('end_date')
                        ->label('Target selesai')
                        ->date('j M Y')
                        ->color(static fn (Project $record) => $record->isLate() ? 'danger' : null)
                        ->helperText(static fn (Project $record) => $record->isLate() ? 'Sudah lewat dari target' : null),
                    Infolists\Components\TextEntry::make('client.name')->label('Klien')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('location')->label('Lokasi')->placeholder('Belum diisi'),
                    Infolists\Components\TextEntry::make('estimate.estimate_number')->label('Dari penawaran')->placeholder('Dibuat langsung'),
                    Infolists\Components\TextEntry::make('notes')->label('Catatan')->visible(static fn (Project $record) => filled($record->notes))->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query) => $query->with(['tasks', 'client']))
            ->defaultSort('end_date')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Proyek')->description(static fn (Project $record) => $record->number)->searchable(['name', 'number'])->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('client.name')->label('Klien')->placeholder('Belum diisi')->searchable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->label('Target selesai')
                    ->date('j M Y')
                    ->sortable()
                    ->color(static fn (Project $record) => $record->isLate() ? 'danger' : null)
                    ->description(static fn (Project $record) => $record->isLate() ? 'Terlambat' : null),
                Tables\Columns\TextColumn::make('progress')->label('Progres')->state(static fn (Project $record) => $record->progress() . '%')->alignEnd(),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(ProjectStatus::class),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->emptyStateHeading('Belum ada proyek')
            ->emptyStateDescription('Buat proyek, lalu isi tugas dan tanggalnya untuk mendapat grafik Gantt.');
    }

    /**
     * Angka uang hanya untuk yang boleh membuka catatan kas.
     */
    private static function showsMoney(): bool
    {
        return AppAccess::allows(PortalApp::Cash);
    }

    private static function moneyEntry(string $key, string $label): Infolists\Components\TextEntry
    {
        return Infolists\Components\TextEntry::make("finance_{$key}")
            ->label($label)
            ->state(static fn (Project $record) => $record->finances()[$key])
            ->formatStateUsing(static fn (int $state) => Overview::money($state))
            ->weight('semibold')
            ->size('lg');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\TasksRelationManager::class,
        ];
    }

    public static function getWidgets(): array
    {
        return [
            Widgets\ProjectsGantt::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'view' => Pages\ViewProject::route('/{record}'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
