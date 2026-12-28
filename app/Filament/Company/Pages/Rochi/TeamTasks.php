<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\ProjectStatus;
use App\Models\Rochi\Project;
use App\Models\Rochi\ProjectTask;
use App\Services\CompanySettingsService;
use App\Services\Rochi\TaskService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class TeamTasks extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/bagi-tugas';

    protected static ?string $title = 'Bagi tugas';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static string $view = 'filament.company.rochi.tasks';

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::Tasks;
    }

    public static function canAccess(): bool
    {
        return EmployeeAttendance::canAccess() && self::isTurnedOn();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')
                ->label('Beri tugas')
                ->modalHeading('Beri tugas')
                ->modalSubmitActionLabel('Kirim tugas')
                ->form([
                    self::peopleField('people')->label('Untuk siapa')->helperText('Bisa beberapa orang. Tiap orang mendapat tugas dan laporannya sendiri.'),
                    ...self::taskFields(),
                ])
                ->action(static function (array $data, TaskService $service) {
                    $service->assign($data['people'], $data);

                    Notification::make()->success()->title('Tugas terkirim ke ' . count($data['people']) . ' orang')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static fn () => ProjectTask::query()->with(['project', 'assignee'])->whereNotNull('assigned_to'))
            ->defaultSort('end_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Tugas')->description(static fn (ProjectTask $record) => $record->project?->name ?? 'Tugas harian')->searchable()->wrap()->weight('medium'),
                Tables\Columns\TextColumn::make('assignee.name')->label('Untuk')->searchable(),
                Tables\Columns\TextColumn::make('end_date')->label('Target')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('state')
                    ->label('Status')
                    ->state(static fn (ProjectTask $record) => $record->statusText())
                    ->color(static fn (ProjectTask $record) => $record->isLate() ? 'danger' : null),
                Tables\Columns\TextColumn::make('report')
                    ->label('Laporan')
                    ->state(static fn (ProjectTask $record) => TaskService::shortResult($record) ?? ($record->reported_at ? 'Tanpa catatan' : null))
                    ->description(static fn (ProjectTask $record) => $record->reported_at?->timezone(CompanySettingsService::getDefaultTimezone())->locale('id')->translatedFormat('j M, H:i'))
                    ->placeholder('Belum ada')
                    ->wrap(),
            ])
            ->filters([
                self::personFilter(),
                Tables\Filters\SelectFilter::make('state')
                    ->label('Status')
                    ->options(['open' => 'Belum selesai', 'late' => 'Terlambat', 'done' => 'Selesai'])
                    ->query(static fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'open' => $query->unfinished(),
                        'late' => $query->unfinished()->whereDate('end_date', '<', company_today()->toDateString()),
                        'done' => $query->where('progress', 100),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('daily')->label('Tugas harian saja')->toggle()->query(static fn (Builder $query) => $query->whereNull('project_id')),
            ])
            ->actions([
                Tables\Actions\Action::make('change')
                    ->label('Ubah')
                    ->modalHeading('Ubah tugas')
                    ->modalSubmitActionLabel('Simpan')
                    ->fillForm(static fn (ProjectTask $record) => [
                        ...$record->only(['assigned_to', 'name', 'project_id', 'notes']),
                        'start_date' => $record->start_date->toDateString(),
                        'end_date' => $record->end_date->toDateString(),
                    ])
                    ->form(static fn (ProjectTask $record) => [self::peopleField('assigned_to', $record)->label('Untuk siapa'), ...self::taskFields($record)])
                    ->action(static fn (ProjectTask $record, array $data) => $record->update(Arr::only($data, ['assigned_to', 'name', 'project_id', 'start_date', 'end_date', 'notes']))),
                Tables\Actions\DeleteAction::make()->modalHeading('Hapus tugas ini?')->modalDescription(static fn (ProjectTask $record) => "{$record->name}, untuk {$record->assignee?->name}. Laporannya ikut terhapus."),
            ])
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->emptyStateHeading('Belum ada tugas')
            ->emptyStateDescription('Tekan Beri tugas, lalu pilih anak magang atau karyawan yang mengerjakan.');
    }

    private static function personFilter(): Tables\Filters\SelectFilter
    {
        return Tables\Filters\SelectFilter::make('assigned_to')->label('Nama')->options(static fn () => TaskService::people(Filament::getTenant()));
    }

    private static function peopleField(string $name, ?ProjectTask $task = null): Select
    {
        $people = TaskService::people(Filament::getTenant());

        // Penerima lama tetap bisa dipilih walau aksesnya sudah dicabut.
        if ($task?->assignee && ! Arr::first($people, static fn (array $group) => isset($group[$task->assigned_to]))) {
            $people['Tanpa akses'] = [$task->assigned_to => $task->assignee->name];
        }

        $ids = array_merge(...array_values(array_map('array_keys', $people)) ?: [[]]);
        $field = Select::make($name)->options($people)->searchable()->required();

        return $task ? $field->in($ids) : $field->multiple()->nestedRecursiveRules([Rule::in($ids)]);
    }

    private static function taskFields(?ProjectTask $task = null): array
    {
        $projects = Project::query()
            ->whereIn('status', ProjectStatus::open())
            ->when($task?->project_id, static fn (Builder $query, int $id) => $query->orWhere('id', $id))
            ->orderBy('name')
            ->pluck('name', 'id');

        return [
            TextInput::make('name')->label('Tugas')->placeholder('Misalnya mengukur panel di gudang')->required()->maxLength(255),
            Select::make('project_id')
                ->label('Proyek')
                ->options($projects)
                ->in($projects->keys()->all())
                ->searchable()
                ->helperText('Kosongkan untuk tugas harian. Kalau diisi, tugasnya ikut masuk jadwal proyek itu.'),
            DatePicker::make('start_date')->label('Mulai')->default(static fn () => company_today()->toDateString())->required(),
            DatePicker::make('end_date')->label('Target selesai')->default(static fn () => company_today()->toDateString())->required()->afterOrEqual('start_date'),
            Textarea::make('notes')->label('Petunjuk')->rows(3)->maxLength(2000),
        ];
    }

    protected function getViewData(): array
    {
        return ['intro' => 'Beri tugas ke anak magang atau karyawan, lalu lihat laporannya di sini. Penerima mendapat pemberitahuan di portal.'];
    }
}
