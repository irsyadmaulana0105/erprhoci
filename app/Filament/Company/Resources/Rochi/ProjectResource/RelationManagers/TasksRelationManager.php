<?php

namespace App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers;

use App\Models\Rochi\Project;
use App\Models\Rochi\ProjectTask;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Tugas';

    protected static ?string $modelLabel = 'tugas';

    protected static bool $isLazy = false;

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Form $form): Form
    {
        /** @var Project $project */
        $project = $this->getOwnerRecord();
        $members = Filament::getTenant()->allUsers()->pluck('name', 'id');

        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->label('Nama tugas')->required()->maxLength(255)->columnSpanFull(),
            Forms\Components\DatePicker::make('start_date')->label('Mulai')->default($project->start_date->toDateString())->required(),
            Forms\Components\DatePicker::make('end_date')->label('Selesai')->required()->afterOrEqual('start_date'),
            Forms\Components\Select::make('assigned_to')->label('Penanggung jawab')->options($members)->in($members->keys()->all()),
            Forms\Components\TextInput::make('progress')->label('Progres')->integer()->minValue(0)->maxValue(100)->default(0)->required()->suffix('%'),
        ]);
    }

    public function table(Table $table): Table
    {
        $refresh = fn () => $this->dispatch('project-tasks-changed');

        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Tugas')->weight('medium'),
                Tables\Columns\TextColumn::make('assignee.name')->label('Penanggung jawab')->placeholder('Belum ditentukan'),
                Tables\Columns\TextColumn::make('start_date')->label('Mulai')->date('j M Y'),
                Tables\Columns\TextColumn::make('end_date')
                    ->label('Selesai')
                    ->date('j M Y')
                    ->color(static fn (ProjectTask $record) => $record->isLate() ? 'danger' : null)
                    ->description(static fn (ProjectTask $record) => $record->isLate() ? 'Terlambat' : null),
                Tables\Columns\TextColumn::make('progress')->label('Progres')->suffix('%')->alignEnd(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Tambah tugas')->after($refresh),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->after($refresh),
                Tables\Actions\DeleteAction::make()->after($refresh),
            ])
            ->emptyStateHeading('Belum ada tugas')
            ->emptyStateDescription('Isi nama, tanggal mulai, dan tanggal selesai untuk tiap pekerjaan.');
    }

    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        $this->dispatch('project-tasks-changed');
    }
}
