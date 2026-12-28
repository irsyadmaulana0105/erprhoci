<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\MyTasks;
use App\Filament\Company\Pages\Rochi\TeamTasks;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\ProjectTask;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class TaskService
{
    /**
     * Satu tugas untuk tiap orang, supaya progres dan laporannya terpisah.
     */
    public function assign(array $userIds, array $data): void
    {
        foreach ($userIds as $userId) {
            ProjectTask::create([...Arr::only($data, ['name', 'project_id', 'start_date', 'end_date', 'notes']), 'assigned_to' => $userId]);
        }
    }

    public function report(User $user, ProjectTask $task, int $progress, ?string $result): void
    {
        abort_unless($task->assigned_to === $user->id, 403);

        $wasDone = $task->progress === 100;
        $task->update(['progress' => $progress, 'result' => $result, 'reported_at' => now()]);

        $giver = $task->created_by !== $user->id ? User::find($task->created_by) : null;

        if ($progress === 100 && ! $wasDone && $giver && $giver->hasCompanyRole($task->company, 'admin') && self::canSeeTasks($giver, $task->company)) {
            PortalNotifier::send($giver, $task->company, "{$user->name} menyelesaikan tugas", $task->name, TeamTasks::getUrl(panel: 'company', tenant: $task->company));
        }
    }

    public static function tellAssignee(ProjectTask $task): void
    {
        $user = $task->assigned_to && $task->assigned_to !== auth()->id() ? User::find($task->assigned_to) : null;

        if ($user && self::canSeeTasks($user, $task->company)) {
            PortalNotifier::send($user, $task->company, 'Tugas baru untuk Anda', "{$task->name}, target {$task->end_date->locale('id')->translatedFormat('j M Y')}", MyTasks::getUrl(panel: 'company', tenant: $task->company));
        }
    }

    /**
     * Isi awal Uraian aktivitas di jurnal magang, dari tugas yang dilaporkan hari ini.
     */
    public function journalDraft(User $user): ?string
    {
        return ProjectTask::query()
            ->with('project')
            ->where('assigned_to', $user->id)
            ->where('reported_at', '>=', company_now()->startOfDay()->utc())
            ->orderBy('reported_at')
            ->get()
            ->map(static fn (ProjectTask $task) => $task->name
                . ($task->project ? " ({$task->project->name})" : '')
                . ($task->progress === 100 ? ', selesai.' : ", progres {$task->progress}%.")
                . (filled($task->result) ? " {$task->result}" : ''))
            ->join("\n") ?: null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function people(Company $company): array
    {
        $types = Employeeship::query()->whereBelongsTo($company)->get()->keyBy('user_id');

        return $company->allUsers()
            ->filter(static fn (User $user) => self::canSeeTasks($user, $company))
            ->sortBy('name')
            ->groupBy(static fn (User $user) => ($types[$user->id]->member_type ?? MemberType::Employee)->getLabel())
            ->map(static fn ($users) => $users->pluck('name', 'id')->all())
            ->all();
    }

    private static function canSeeTasks(User $user, Company $company): bool
    {
        return in_array(PortalApp::Attendance, AppAccess::appsFor($user, $company), true);
    }

    public static function shortResult(ProjectTask $task): ?string
    {
        return filled($task->result) ? Str::limit($task->result, 120) : null;
    }
}
