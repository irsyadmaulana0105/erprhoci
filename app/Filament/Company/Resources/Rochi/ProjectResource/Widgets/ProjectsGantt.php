<?php

namespace App\Filament\Company\Resources\Rochi\ProjectResource\Widgets;

use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Models\Rochi\Project;
use App\Services\Rochi\GanttChart;
use Filament\Widgets\Widget;

class ProjectsGantt extends Widget
{
    protected static string $view = 'filament.company.rochi.projects-gantt-widget';

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $projects = Project::query()
            ->with(['tasks', 'client'])
            ->whereNot('status', ProjectStatus::Completed)
            ->orderBy('start_date')
            ->get();

        return [
            'chart' => GanttChart::forProjects(
                $projects,
                static fn (Project $project) => ProjectResource::getUrl('view', ['record' => $project]),
            ),
        ];
    }
}
