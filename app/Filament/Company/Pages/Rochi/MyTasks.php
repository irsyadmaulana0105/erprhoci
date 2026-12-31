<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Models\Rochi\ProjectTask;
use App\Services\Rochi\TaskService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class MyTasks extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/tugas';

    protected static ?string $title = 'Tugas saya';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string $view = 'filament.company.rochi.my-tasks';

    #[Url]
    public string $status = 'open';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::Tasks;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('Tambah tugas')
                ->modalHeading('Tambah tugas sendiri')
                ->modalSubmitActionLabel('Simpan tugas')
                ->form([
                    TextInput::make('name')->label('Tugas')->placeholder('Misalnya merapikan foto katalog')->required()->maxLength(255),
                    DatePicker::make('end_date')->label('Target selesai')->default(static fn () => company_today()->toDateString())->minDate(static fn () => company_today()->toDateString())->required(),
                    Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(2000),
                ])
                ->action(static function (array $data, TaskService $service) {
                    $service->assign([auth()->id()], [...$data, 'start_date' => company_today()->toDateString()]);

                    Notification::make()->success()->title('Tugas tersimpan')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->tasks($this->status === 'done')->with(['project', 'author']))
            ->defaultSort('end_date')
            ->contentGrid(['lg' => 2])
            ->columns([
                Tables\Columns\Layout\Stack::make([
                    Tables\Columns\TextColumn::make('name')->weight('semibold')->size('base')->wrap()->searchable(ProjectTask::query()->where('assigned_to', auth()->id())->count() > 5),
                    Tables\Columns\TextColumn::make('source')->state(static fn (ProjectTask $record) => $record->project ? "Proyek {$record->project->name}" : ($record->created_by === auth()->id() ? 'Tugas harian, ditambah sendiri' : 'Tugas harian dari ' . ($record->author?->name ?? 'admin')))->color('gray')->wrap(),
                    Tables\Columns\TextColumn::make('notes')->placeholder('Tanpa petunjuk')->wrap(),
                    Tables\Columns\TextColumn::make('state')
                        ->state(static fn (ProjectTask $record) => $record->statusText() . ', target ' . $record->end_date->locale('id')->translatedFormat('j M Y'))
                        ->color(static fn (ProjectTask $record) => $record->isLate() ? 'danger' : null)
                        ->weight('medium')
                        ->wrap(),
                    Tables\Columns\TextColumn::make('result')->formatStateUsing(static fn (string $state) => "Laporan: {$state}")->placeholder('Belum ada laporan')->color('gray')->wrap(),
                ])->space(2),
            ])
            ->actions([
                Tables\Actions\Action::make('report')
                    ->label('Lapor progres')
                    ->button()
                    ->color(static fn (ProjectTask $record) => $record->progress === 100 ? 'gray' : 'primary')
                    ->modalHeading(static fn (ProjectTask $record) => $record->name)
                    ->modalSubmitActionLabel('Simpan laporan')
                    ->fillForm(static fn (ProjectTask $record) => $record->only(['progress', 'result']))
                    ->form([
                        TextInput::make('progress')->label('Progres')->integer()->minValue(0)->maxValue(100)->required()->suffix('%')->helperText('Isi 100 kalau sudah selesai.'),
                        Textarea::make('result')->label('Hasil atau kendala')->placeholder('Apa yang sudah dikerjakan')->rows(3)->maxLength(2000),
                    ])
                    ->action(static function (ProjectTask $record, array $data, TaskService $service) {
                        $service->report(auth()->user(), $record, (int) $data['progress'], $data['result']);

                        Notification::make()->success()->title('Laporan tersimpan')->send();
                    }),
                Tables\Actions\Action::make('finish')
                    ->label('Tandai selesai')
                    ->button()
                    ->color('gray')
                    ->visible(static fn (ProjectTask $record) => $record->progress < 100)
                    ->action(static function (ProjectTask $record, TaskService $service) {
                        $service->report(auth()->user(), $record, 100, $record->result);

                        Notification::make()->success()->title('Tugas selesai')->send();
                    }),
                Tables\Actions\Action::make('delete')
                    ->label('Hapus')
                    ->color('danger')
                    ->visible(static fn (ProjectTask $record) => $record->isOwnNote(auth()->user()))
                    ->requiresConfirmation()
                    ->modalHeading('Hapus tugas ini?')
                    ->modalDescription(static fn (ProjectTask $record) => $record->name)
                    ->action(static function (ProjectTask $record) {
                        abort_unless($record->isOwnNote(auth()->user()), 403);
                        $record->delete();
                    }),
            ])
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->emptyStateHeading(fn () => $this->status === 'done' ? 'Belum ada tugas yang selesai' : 'Tidak ada tugas yang belum selesai')
            ->emptyStateDescription(fn () => $this->status === 'done' ? 'Tugas yang progresnya 100% pindah ke sini.' : 'Tugas dari admin muncul di sini. Anda juga bisa menambah tugas sendiri.');
    }

    protected function getViewData(): array
    {
        return [
            'intro' => 'Laporkan progres sebelum absen pulang. Untuk magang, tugas yang dilaporkan hari ini otomatis menjadi isi awal jurnal.',
            'tabs' => [
                'open' => ['Belum selesai', $this->tasks(false)->count()],
                'done' => ['Selesai', $this->tasks(true)->count()],
            ],
        ];
    }

    private function tasks(bool $isDone): Builder
    {
        $query = ProjectTask::query()->where('assigned_to', auth()->id());

        return $isDone ? $query->where('progress', 100) : $query->unfinished();
    }
}
