<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\ProjectStatus;
use App\Models\Rochi\Project;
use App\Models\Rochi\ProjectTask;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Menghitung posisi batang Gantt dalam satuan hari, supaya tampilan tinggal menggambar.
 */
readonly class GanttChart
{
    /**
     * @param  Collection<int, array{label: string, detail: ?string, url: ?string, offset: int, days: int, progress: int, late: bool, start: CarbonImmutable, end: CarbonImmutable}>  $rows
     */
    private function __construct(
        public Collection $rows,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $today,
    ) {}

    public static function forProject(Project $project): self
    {
        $tasks = $project->tasks()->with('assignee')->get();

        return self::build(
            $tasks->map(static fn (ProjectTask $task) => [
                'label' => $task->name,
                'detail' => $task->assignee?->name,
                'url' => null,
                'start' => $task->start_date,
                'end' => $task->end_date,
                'progress' => $task->progress,
                'late' => $task->isLate(),
            ]),
            $project->start_date,
            $project->end_date,
        );
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @param  callable(Project): string  $url
     */
    public static function forProjects(Collection $projects, callable $url): self
    {
        return self::build($projects->map(static fn (Project $project) => [
            'label' => $project->name,
            'detail' => $project->client?->name,
            'url' => $url($project),
            'start' => $project->start_date,
            'end' => $project->end_date,
            'progress' => $project->status === ProjectStatus::Completed ? 100 : $project->progress(),
            'late' => $project->isLate(),
        ]));
    }

    private static function build(Collection $rows, ?CarbonInterface $from = null, ?CarbonInterface $until = null): self
    {
        $today = self::day(company_today());
        $starts = $rows->pluck('start')->push($from)->filter()->map(self::day(...));
        $ends = $rows->pluck('end')->push($until)->filter()->map(self::day(...));

        $start = ($starts->min() ?? $today)->startOfWeek(CarbonInterface::MONDAY);
        $end = ($ends->max() ?? $today)->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        return new self(
            $rows->map(static function (array $row) use ($start) {
                $rowStart = self::day($row['start']);
                $rowEnd = self::day($row['end']);

                return [
                    ...$row,
                    'start' => $rowStart,
                    'end' => $rowEnd,
                    'offset' => (int) $start->diffInDays($rowStart),
                    'days' => (int) $rowStart->diffInDays($rowEnd) + 1,
                ];
            })->values(),
            $start,
            $end,
            $today,
        );
    }

    private static function day(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString(), 'UTC');
    }

    public function totalDays(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    public function dayWidth(): int
    {
        return match (true) {
            $this->totalDays() <= 49 => 26,
            $this->totalDays() <= 133 => 12,
            default => 5,
        };
    }

    public function todayOffset(): ?int
    {
        return $this->today->betweenIncluded($this->start, $this->end)
            ? (int) $this->start->diffInDays($this->today)
            : null;
    }

    /**
     * @return array<int, array{label: string, offset: int, days: int}>
     */
    public function months(): array
    {
        $months = [];

        for ($cursor = $this->start; $cursor <= $this->end; $cursor = $cursor->startOfMonth()->addMonth()) {
            $last = $cursor->endOfMonth()->startOfDay()->min($this->end);
            $days = (int) $cursor->diffInDays($last) + 1;

            $months[] = [
                'label' => $days * $this->dayWidth() >= 64 ? $cursor->locale('id')->translatedFormat('F Y') : '',
                'offset' => (int) $this->start->diffInDays($cursor),
                'days' => $days,
            ];
        }

        return $months;
    }

    /**
     * @return array<int, array{label: string, offset: int}>
     */
    public function weeks(): array
    {
        $weeks = [];

        for ($cursor = $this->start; $cursor <= $this->end; $cursor = $cursor->addWeek()) {
            $weeks[] = [
                'label' => (string) $cursor->day,
                'offset' => (int) $this->start->diffInDays($cursor),
            ];
        }

        return $weeks;
    }
}
