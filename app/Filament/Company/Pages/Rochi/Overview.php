<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\ProjectStatus;
use App\Models\Rochi\Project;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttentionItem;
use App\Services\Rochi\AttentionService;
use Filament\Facades\Filament;
use Filament\Pages\Page;

class Overview extends Page
{
    protected static ?string $slug = 'ringkasan';

    protected static ?string $title = 'Menu portal';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static string $view = 'filament.company.rochi.overview';

    protected function getViewData(): array
    {
        $attention = app(AttentionService::class);
        $company = Filament::getTenant();
        $user = auth()->user();
        $apps = AppAccess::appsFor($user, $company);

        $items = $attention->dueReminders($company)
            ->filter(static fn (AttentionItem $item) => $item->userId === null || $item->userId === $user->id)
            ->concat($attention->documentItems($company))
            ->filter(static fn (AttentionItem $item) => AppAccess::matches($apps, $item->apps()));

        return [
            'apps' => $apps,
            'showsAttention' => AppAccess::matches($apps, [PortalApp::Documents, PortalApp::Projects]),
            'lateItems' => $items->filter(static fn (AttentionItem $item) => $item->isLate),
            'upcomingItems' => $items->reject(static fn (AttentionItem $item) => $item->isLate),
            'daysBefore' => config('portal.reminders.days_before'),
            'attendance' => in_array(PortalApp::Attendance, $apps, true) ? app(AttendanceService::class)->current($user) : null,
            'timezone' => CompanySettingsService::getDefaultTimezone(),
            'projects' => in_array(PortalApp::Projects, $apps, true)
                ? Project::query()->with(['tasks', 'client'])->where('status', ProjectStatus::Active)->orderBy('end_date')->get()
                : collect(),
        ];
    }
}
