<?php

use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Resources\Rochi\ProjectResource\Pages;
use App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers\TasksRelationManager;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\Project;
use App\Services\CompanySettingsService;
use App\Services\Rochi\GanttChart;
use App\Services\Rochi\TeamService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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

it('shows contract value, costs, and what is left to cash users only', function () {
    useRupiah($this->testCompany);
    $entry = fn (string $type, int $amount, bool $isPaid = true) => $this->project->cashEntries()->create(['company_id' => $this->testCompany->id, 'type' => $type, 'date' => '2026-01-05', 'description' => 'Uji', 'category' => 'Uji', 'amount' => $amount, 'is_paid' => $isPaid]);
    $entry('pemasukan', 500_000_000);
    $entry('operasional', 120_000_000);
    $entry('capex', 30_000_000);
    $entry('reimburse', 7_000_000, false);

    livewire(Pages\ViewProject::class, ['record' => $this->project->id])->assertSee('Isi nilai kontrak dulu');

    // Tanpa nilai sendiri, dipakai total penawaran asalnya.
    $estimate = Estimate::create([...['company_id' => $this->testCompany->id, 'currency_code' => 'IDR'], 'status' => 'draft', 'date' => '2026-03-01', 'expiration_date' => '2026-03-31', 'estimate_number' => 'SPH-1']);
    DB::table('estimates')->where('id', $estimate->id)->update(['total' => 900_000_000]);
    $this->project->update(['estimate_id' => $estimate->id]);
    expect($this->project->fresh()->finances())->toBe(['contract' => 900_000_000, 'received' => 500_000_000, 'spent' => 150_000_000, 'unpaid' => 7_000_000, 'left' => 750_000_000]);

    livewire(Pages\EditProject::class, ['record' => $this->project->id])->fillForm(['contract_value' => '1.000.000'])->call('save')->assertHasNoFormErrors();
    expect($this->project->fresh()->contract_value)->toBe(100_000_000);
    livewire(Pages\ViewProject::class, ['record' => $this->project->id])
        ->assertSeeInOrder(['Rp1.000.000', 'Rp5.000.000', 'Rp1.500.000', 'Belum termasuk reimburse Rp70.000', '-Rp500.000', 'Biaya melebihi nilai kontrak']);

    $member = app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), ['name' => 'Teknisi', 'email' => 'teknisi@example.com', 'password' => 'rahasia-123', 'role' => 'editor', 'apps' => ['proyek']]);
    $this->actingAs($member->fresh());
    livewire(Pages\ViewProject::class, ['record' => $this->project->id])->assertOk()->assertDontSee('Nilai kontrak')->assertDontSee('Rp1.000.000');
    livewire(Pages\EditProject::class, ['record' => $this->project->id])->assertDontSee('Nilai kontrak')->fillForm(['name' => 'Gudang baru'])->call('save')->assertHasNoFormErrors();
    expect($this->project->fresh())->name->toBe('Gudang baru')->contract_value->toBe(100_000_000);
});

it('creates a project and renders the list, chart, and overview', function () {
    livewire(Pages\CreateProject::class)
        ->fillForm(['name' => 'Kantor', 'start_date' => '2026-03-01', 'end_date' => '2026-04-01', 'status' => ProjectStatus::Active->value])
        ->call('create')
        ->assertHasNoFormErrors();

    livewire(Pages\ListProjects::class)->assertOk()->assertSee('Kantor');
    livewire(Overview::class)->assertOk()->assertSee('Gudang');
});
