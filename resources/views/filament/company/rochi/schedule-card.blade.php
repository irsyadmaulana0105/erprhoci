@use('App\Filament\Company\Resources\Rochi\ProjectResource')
<section class="portal-card portal-schedule" aria-labelledby="schedule-heading">
    <div class="portal-card-head">
        <h2 id="schedule-heading">Jadwal proyek</h2>
        <a href="{{ ProjectResource::getUrl() }}">Buka tracking proyek</a>
    </div>
    @if ($schedule->rows->isEmpty())
        <p>Belum ada proyek yang direncanakan atau berjalan. <a class="portal-link" href="{{ ProjectResource::getUrl('create') }}">Buat proyek pertama</a>.</p>
    @else
        @include('filament.company.rochi.gantt', ['chart' => $schedule, 'rowHeading' => 'Proyek'])
    @endif
</section>
