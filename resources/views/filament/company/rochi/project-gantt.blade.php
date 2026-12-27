<div>
    @include('filament.company.rochi.gantt', [
        'chart' => \App\Services\Rochi\GanttChart::forProject($getRecord()),
        'empty' => 'Belum ada tugas. Tambahkan tugas pertama di tabel di bawah, grafiknya langsung muncul di sini.',
    ])
</div>
