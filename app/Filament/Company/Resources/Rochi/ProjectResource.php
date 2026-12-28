<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Resources\Rochi\ProjectResource\Pages;
use App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers;
use App\Filament\Company\Resources\Rochi\ProjectResource\Widgets;
use App\Models\Rochi\Project;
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

    protected static ?string $slug = 'projects';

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
