<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Jadwal proyek yang belum selesai</x-slot>

        @include('filament.company.rochi.gantt', [
            'chart' => $chart,
            'rowHeading' => 'Proyek',
            'empty' => 'Tidak ada proyek yang sedang direncanakan atau berjalan.',
        ])
    </x-filament::section>
</x-filament-widgets::widget>
