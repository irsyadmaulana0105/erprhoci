@use('App\Filament\Company\Pages\Rochi')
@if (filament()->getTenant() && \App\Services\Rochi\AppAccess::appsForRoute(request()->route()) === [\App\Enums\Rochi\PortalApp::Attendance])
    <nav class="employee-nav" aria-label="Menu cepat">
        @foreach ([
            'Beranda' => [Rochi\EmployeeHome::class, 'heroicon-o-home'],
            'Tugas' => [Rochi\MyTasks::class, 'heroicon-o-clipboard-document-check'],
            'Absen' => [Rochi\AttendancePage::class, 'heroicon-o-clock'],
            'Riwayat' => [Rochi\AttendanceHistory::class, 'heroicon-o-calendar-days'],
            'Profil' => [Rochi\EmployeeProfile::class, 'heroicon-o-user-circle'],
        ] as $label => [$page, $icon])
            @continue(! $page::canAccess())
            <a href="{{ $page::getUrl() }}" @if (request()->routeIs($page::getRouteName())) aria-current="page" @endif>
                <span><x-filament::icon :icon="$icon" class="h-6 w-6" /></span>
                {{ $label }}
            </a>
        @endforeach
    </nav>
@endif
