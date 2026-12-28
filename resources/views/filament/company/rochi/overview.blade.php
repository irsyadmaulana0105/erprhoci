@php
    use App\Enums\Rochi\PortalApp;
    use App\Filament\Company\Pages\Rochi\AttendancePage;
    use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
    use App\Filament\Company\Resources\Rochi\CashEntryResource;
    use App\Filament\Company\Resources\Rochi\ProjectResource;
    use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
    use App\Filament\Company\Resources\Sales\EstimateResource;
@endphp

<x-filament-panels::page>
    @if ($apps === [])
        <p class="max-w-prose text-gray-700 dark:text-gray-300">Akun Anda belum diberi akses ke aplikasi apa pun. Minta pemilik portal membukanya di menu Pengguna.</p>
    @endif

    <nav aria-label="Aplikasi" class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-4">
        @foreach ($apps as $app)
            <div class="flex flex-col rounded-md border border-gray-300 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
                <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $app->getLabel() }}</h2>
                <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                    @if ($app === PortalApp::Attendance)
                        @if (! $attendance)
                            Belum absen masuk hari ini.
                        @elseif (! $attendance->out_at)
                            Masuk pukul {{ $attendance->in_at->timezone($timezone)->format('H:i') }}, belum absen pulang.
                        @else
                            Absen hari ini sudah lengkap.
                        @endif
                    @elseif ($app === PortalApp::Projects)
                        {{ $projects->isEmpty() ? 'Belum ada proyek berjalan.' : $projects->count() . ' proyek berjalan.' }}
                    @else
                        {{ $app->getDescription() }}.
                    @endif
                </p>
                <div class="mt-auto pt-4">
                    @if ($app === PortalApp::Documents)
                        <div class="mb-3 flex flex-wrap gap-x-5">
                        @foreach (['Penawaran baru' => EstimateResource::getUrl('create'), 'PO baru' => PurchaseOrderResource::getUrl('create'), 'Surat jalan baru' => DeliveryNoteResource::getUrl('create')] as $label => $url)
                            <a href="{{ $url }}" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-600 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600 dark:text-primary-400">{{ $label }}</a>
                        @endforeach
                        </div>
                    @endif
                    <x-filament::button tag="a" size="lg" :href="match ($app) {
                        PortalApp::Documents => EstimateResource::getUrl(),
                        PortalApp::Projects => ProjectResource::getUrl(),
                        PortalApp::Attendance => AttendancePage::getUrl(),
                        PortalApp::Cash => CashEntryResource::getUrl(),
                    }">Buka {{ $app->getLabel() }}</x-filament::button>
                </div>
            </div>
        @endforeach
    </nav>

    @if ($showsAttention)
    <div class="grid grid-cols-1 gap-8 xl:grid-cols-3">
        <section class="xl:col-span-2" aria-labelledby="attention-heading">
            <h2 id="attention-heading" class="text-lg font-semibold text-gray-950 dark:text-white">Perlu ditindaklanjuti</h2>

            @if ($lateItems->isEmpty() && $upcomingItems->isEmpty())
                <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">
                    Tidak ada yang terlambat atau jatuh tempo dalam {{ $daysBefore }} hari ke depan.
                </p>
            @endif

            @foreach (['Terlambat' => $lateItems, 'Segera' => $upcomingItems] as $heading => $items)
                @if ($items->isNotEmpty())
                    <h3 @class([
                        'mt-5 text-sm font-semibold',
                        'text-danger-700 dark:text-danger-400' => $heading === 'Terlambat',
                        'text-gray-700 dark:text-gray-300' => $heading === 'Segera',
                    ])>{{ $heading }} ({{ $items->count() }})</h3>
                    <ul class="mt-2 divide-y divide-gray-300 border-y border-gray-300 dark:divide-gray-700 dark:border-gray-700">
                        @foreach ($items as $item)
                            <li>
                                <a href="{{ $item->url }}" class="flex min-h-11 flex-col gap-x-6 gap-y-1 py-3 hover:bg-primary-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600 sm:flex-row sm:items-baseline sm:px-3 dark:hover:bg-gray-800">
                                    <span class="w-28 shrink-0 text-sm text-gray-600 dark:text-gray-400">{{ $item->label }}</span>
                                    <span class="min-w-0 flex-1 font-medium text-gray-950 dark:text-white">{{ $item->title }}</span>
                                    <span class="text-sm text-gray-700 dark:text-gray-300">{{ $item->detail }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </section>

        @if (in_array(PortalApp::Projects, $apps, true))
        <section aria-labelledby="projects-heading">
            <h2 id="projects-heading" class="text-lg font-semibold text-gray-950 dark:text-white">Proyek berjalan</h2>

            @forelse ($projects as $project)
                <a href="{{ ProjectResource::getUrl('view', ['record' => $project]) }}" class="mt-4 block rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-600">
                    <span class="flex items-baseline justify-between gap-4">
                        <span class="font-medium text-gray-950 hover:underline dark:text-white">{{ $project->name }}</span>
                        <span class="text-sm tabular-nums text-gray-700 dark:text-gray-300">{{ $project->progress() }}%</span>
                    </span>
                    <span class="mt-2 block h-2 bg-gray-300 dark:bg-gray-700" aria-hidden="true">
                        <span @class(['block h-2', 'bg-danger-600' => $project->isLate(), 'bg-primary-500' => ! $project->isLate()]) style="width: {{ $project->progress() }}%"></span>
                    </span>
                    <span class="mt-1 block text-sm text-gray-600 dark:text-gray-400">
                        Target {{ $project->end_date->locale('id')->translatedFormat('j M Y') }}{{ $project->isLate() ? ', terlambat' : '' }}
                    </span>
                </a>
            @empty
                <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">Belum ada proyek berstatus Berjalan.</p>
            @endforelse
        </section>
        @endif
    </div>
    @endif
</x-filament-panels::page>
