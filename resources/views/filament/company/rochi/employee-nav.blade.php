@use('App\Filament\Company\Pages\Rochi')
@if (filament()->getTenant() && \App\Services\Rochi\AppAccess::appsForRoute(request()->route()) === [\App\Enums\Rochi\PortalApp::Attendance])
    @php($isSuperadmin = auth()->user()->ownsCompany(filament()->getTenant()))
    <nav class="employee-nav" aria-label="Menu cepat">
        @foreach ([
            'Beranda' => [Rochi\EmployeeHome::class, 'heroicon-o-home'],
            'Tugas' => [Rochi\MyTasks::class, 'heroicon-o-clipboard-document-check'],
            ...($isSuperadmin ? [
                'Rekap' => [Rochi\MonthlyRecap::class, 'heroicon-o-table-cells'],
                'Atur absen' => [Rochi\EmployeeSettings::class, 'heroicon-o-cog-6-tooth'],
            ] : [
                'Riwayat' => [Rochi\AttendanceHistory::class, 'heroicon-o-calendar-days'],
                'Izin' => [Rochi\LeaveRequests::class, 'heroicon-o-calendar'],
            ]),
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
