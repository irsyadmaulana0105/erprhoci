@php
    use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
    use App\Filament\Company\Resources\Rochi\ProjectResource;
    use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
    use App\Filament\Company\Resources\Sales\EstimateResource;
@endphp

<x-filament-panels::page>
    <nav aria-label="Buat dokumen baru" class="flex flex-wrap gap-3">
        <x-filament::button tag="a" :href="EstimateResource::getUrl('create')">Buat penawaran</x-filament::button>
        <x-filament::button tag="a" color="gray" :href="PurchaseOrderResource::getUrl('create')">Buat PO</x-filament::button>
        <x-filament::button tag="a" color="gray" :href="DeliveryNoteResource::getUrl('create')">Buat surat jalan</x-filament::button>
        <x-filament::button tag="a" color="gray" :href="ProjectResource::getUrl('create')">Buat proyek</x-filament::button>
    </nav>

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
    </div>
</x-filament-panels::page>
