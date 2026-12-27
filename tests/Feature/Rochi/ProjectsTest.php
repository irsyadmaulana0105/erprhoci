<?php

use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Resources\Rochi\ProjectResource\Pages;
use App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers\TasksRelationManager;
use App\Models\Rochi\Project;
use App\Services\CompanySettingsService;
use App\Services\Rochi\GanttChart;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

beforeEach(function () {
    // Zona waktu dari factory acak, padahal hari ini bergantung padanya.
    $this->testCompany->locale->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);

    Carbon::setTestNow('2026-03-11 05:00:00');
    $this->project = Project::create(['name' => 'Gudang', 'status' => 'active', 'start_date' => '2026-03-04', 'end_date' => '2026-03-31']);
});

afterEach(fn () => Carbon::setTestNow());

it('places bars by day from the monday of the first week', function () {
    $this->project->tasks()->create(['name' => 'Fondasi', 'start_date' => '2026-03-04', 'end_date' => '2026-03-06', 'progress' => 50]);
    $this->project->tasks()->create(['name' => 'Atap', 'start_date' => '2026-03-20', 'end_date' => '2026-03-20']);

    $chart = GanttChart::forProject($this->project);

    expect($chart->start->toDateString())->toBe('2026-03-02')
        ->and($chart->end->toDateString())->toBe('2026-04-05')
        ->and($chart->totalDays())->toBe(35)
        ->and($chart->todayOffset())->toBe(9)
        ->and($chart->rows[0])->offset->toBe(2)->days->toBe(3)->late->toBeTrue()
        ->and($chart->rows[1])->offset->toBe(18)->days->toBe(1)->late->toBeFalse()
        ->and(collect($chart->months())->sum('days'))->toBe(35);
});

it('weighs project progress by task duration', function () {
    expect($this->project->progress())->toBe(0);

    $this->project->tasks()->create(['name' => 'Panjang', 'start_date' => '2026-03-01', 'end_date' => '2026-03-09', 'progress' => 0]);
    $this->project->tasks()->create(['name' => 'Pendek', 'start_date' => '2026-03-10', 'end_date' => '2026-03-10', 'progress' => 100]);

    expect($this->project->fresh()->progress())->toBe(10);
});

it('adds and edits tasks and refreshes the chart', function () {
    livewire(TasksRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => Pages\ViewProject::class])
        ->callTableAction('create', data: ['name' => 'Cat dinding', 'start_date' => '2026-03-12', 'end_date' => '2026-03-15', 'progress' => 0])
        ->assertHasNoTableActionErrors()
        ->assertDispatched('project-tasks-changed')
        ->callTableAction('create', data: ['name' => 'Salah', 'start_date' => '2026-03-12', 'end_date' => '2026-03-01', 'progress' => 120])
        ->assertHasTableActionErrors(['end_date', 'progress']);

    livewire(Pages\ViewProject::class, ['record' => $this->project->id])->assertOk()->assertSee('Cat dinding');
});

it('creates a project and renders the list, chart, and overview', function () {
    livewire(Pages\CreateProject::class)
        ->fillForm(['name' => 'Kantor', 'start_date' => '2026-03-01', 'end_date' => '2026-04-01', 'status' => ProjectStatus::Active->value])
        ->call('create')
        ->assertHasNoFormErrors();

    livewire(Pages\ListProjects::class)->assertOk()->assertSee('Kantor');
    livewire(Overview::class)->assertOk()->assertSee('Gudang');
});
