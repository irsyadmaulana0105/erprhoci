<section class="portal-card portal-shift" aria-labelledby="shift-heading">
    <h2 id="shift-heading">Absen Anda hari ini</h2>
    <p class="portal-shift-status">
        @if (! $day['in'])
            Belum absen masuk
        @elseif (! $day['out'])
            Masuk pukul {{ $day['in'] }}, belum absen pulang
        @else
            Masuk pukul {{ $day['in'] }}, pulang pukul {{ $day['out'] }}
        @endif
    </p>
    @include('filament.company.rochi.day-line')
    @if ($day['late'])
        <p>{{ $day['late'] }}.</p>
    @endif
    @if ($day['journalMissing'])
        <p>Jurnal MagangHub hari ini belum diisi.</p>
    @endif
    @if ($next = $this->nextClock())
        @include('filament.company.rochi.clock-actions', ['next' => $next, 'places' => $this->clockPlaces()])
    @elseif ($day['journalMissing'])
        <a class="portal-button" href="{{ \App\Filament\Company\Pages\Rochi\AttendancePage::getUrl() }}">Isi jurnal</a>
    @endif
</section>
