<?php

use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\MyTasks;
use App\Filament\Company\Pages\Rochi\TeamTasks;
use App\Filament\Company\Resources\Rochi\ProjectResource\Pages\ViewProject;
use App\Filament\Company\Resources\Rochi\ProjectResource\RelationManagers\TasksRelationManager;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\Project;
use App\Models\Rochi\ProjectTask;
use App\Models\User;
use App\Services\Rochi\TaskService;
use App\Services\Rochi\TeamService;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $add = fn (string $name, array $apps = ['absensi']) => app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), [
        'name' => $name, 'email' => str($name)->slug() . '@example.com', 'password' => 'rahasia-123', 'role' => 'editor', 'apps' => $apps, 'member_type' => 'magang',
    ]);
    [$this->sari, $this->budi, $this->outsider] = [$add('Sari Uji'), $add('Budi Uji'), $add('Tanpa Absen', ['dokumen'])];
    $this->loginAs = function (User $user) {
        session()->forget('password_hash_web');
        $this->actingAs($user->fresh());
    };
    $this->project = Project::create(['name' => 'Panel uji', 'number' => 'PRJ-1', 'status' => 'active', 'start_date' => company_today(), 'end_date' => company_today()->addWeek()]);
});

function giveTask(array $people, array $data = [])
{
    return livewire(TeamTasks::class)->callAction('assign', ['people' => $people, 'name' => 'Foto katalog', 'start_date' => company_today()->toDateString(), 'end_date' => company_today()->toDateString(), ...$data]);
}

it('gives every chosen intern their own daily task and tells them', function () {
    giveTask([$this->sari->id, $this->budi->id], ['notes' => 'Dua belas foto'])->assertHasNoActionErrors();

    expect(ProjectTask::pluck('assigned_to')->all())->toBe([$this->sari->id, $this->budi->id])
        ->and(ProjectTask::whereNotNull('project_id')->count())->toBe(0)
        ->and($this->sari->notifications()->sole()->data['title'])->toBe('Tugas baru untuk Anda');

    $other = ProjectTask::where('assigned_to', $this->budi->id)->sole();
    ($this->loginAs)($this->sari);
    livewire(EmployeeHome::class)->assertViewHas('taskCount', 1);
    livewire(MyTasks::class)->assertSee('Dua belas foto')->assertCanSeeTableRecords([ProjectTask::where('assigned_to', $this->sari->id)->sole()])->assertCanNotSeeTableRecords([$other]);
    livewire(TeamTasks::class)->assertForbidden();
});

it('refuses people without the employee app', function () {
    giveTask([$this->outsider->id])->assertHasActionErrors();

    expect(ProjectTask::count())->toBe(0);
});

it('puts a project task in the project schedule and shows it to the intern', function () {
    giveTask([$this->sari->id], ['project_id' => $this->project->id])->assertHasNoActionErrors();
    $task = ProjectTask::sole();

    livewire(TasksRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])->assertCanSeeTableRecords([$task]);

    ($this->loginAs)($this->sari);
    livewire(MyTasks::class)->assertSee('Proyek Panel uji')->assertTableActionHidden('delete', $task);

    $this->project->update(['status' => 'on_hold']);
    livewire(MyTasks::class)->assertCanNotSeeTableRecords([$task]);
});

it('reports progress, tells the giver when done and fills the journal', function () {
    giveTask([$this->sari->id]);
    $task = ProjectTask::sole();

    ($this->loginAs)($this->budi);
    expect(fn () => app(TaskService::class)->report($this->budi, $task, 100, null))->toThrow(HttpException::class);

    ($this->loginAs)($this->sari);
    Attendance::create(['user_id' => $this->sari->id, 'member_type' => 'magang', 'date' => company_today(), 'in_at' => now(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);
    livewire(MyTasks::class)->callTableAction('report', $task, ['progress' => 101])->assertHasTableActionErrors(['progress']);
    livewire(MyTasks::class)->callTableAction('report', $task, ['progress' => 50, 'result' => 'Enam foto jadi.'])->assertHasNoTableActionErrors();
    expect($this->testUser->notifications()->count())->toBe(0);
    livewire(EmployeeHome::class)->mountAction('journal')->assertActionDataSet(['activity' => 'Foto katalog, progres 50%. Enam foto jadi.']);

    livewire(MyTasks::class)->callTableAction('finish', $task);
    livewire(MyTasks::class)->assertCanNotSeeTableRecords([$task])->set('status', 'done')->assertCanSeeTableRecords([$task]);
    expect($task->fresh())->progress->toBe(100)->result->toBe('Enam foto jadi.')
        ->and($this->testUser->notifications()->sole()->data['title'])->toBe('Sari Uji menyelesaikan tugas');

    ($this->loginAs)($this->testUser);
    livewire(TeamTasks::class)->assertSee('Enam foto jadi.')->assertSee('Selesai');
});

it('lets interns add and delete their own daily tasks', function () {
    ($this->loginAs)($this->sari);
    livewire(MyTasks::class)->callAction('add', ['name' => 'Rapikan gudang', 'end_date' => company_today()->toDateString()])->assertHasNoActionErrors();
    $task = ProjectTask::sole();
    expect($task)->assigned_to->toBe($this->sari->id)->project_id->toBeNull()->and($this->sari->notifications()->count())->toBe(0);

    livewire(MyTasks::class)->callTableAction('delete', $task);
    expect(ProjectTask::count())->toBe(0);
});

it('lets the admin change the person and delete the task', function () {
    giveTask([$this->sari->id]);
    $task = ProjectTask::sole();

    livewire(TeamTasks::class)->callTableAction('change', $task, ['assigned_to' => $this->budi->id])->assertHasNoTableActionErrors();
    expect($task->fresh()->assigned_to)->toBe($this->budi->id)->and($this->budi->notifications()->count())->toBe(1);

    livewire(TeamTasks::class)->callTableAction('delete', $task);
    expect(ProjectTask::count())->toBe(0);
});
