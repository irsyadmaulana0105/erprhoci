@php($minute = round(($now->hour * 60 + $now->minute) / 14.4, 2))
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
    {{-- Garis 24 jam: batang untuk jam kerja, garis tegak untuk jam sekarang. --}}
    <div class="portal-line" aria-hidden="true" wire:ignore>
        @if ($day['from'] !== null)
            <span class="portal-line-work" style="left: {{ $day['from'] }}%; width: {{ max(0, ($day['until'] ?? $minute) - $day['from']) }}%" x-bind:style="{ left: '{{ $day['from'] }}%', width: Math.max(0, ({{ $day['until'] ?? 'now' }}) - {{ $day['from'] }}) + '%' }"></span>
        @endif
        <span class="portal-line-now" style="left: {{ $minute }}%" x-bind:style="{ left: now + '%' }"></span>
    </div>
    <div class="portal-hours" aria-hidden="true"><span>00</span><span>06</span><span>12</span><span>18</span><span>24</span></div>
    @if ($day['journalMissing'])
        <p>Jurnal MagangHub hari ini belum diisi.</p>
    @endif
    @if (! $day['out'] || $day['journalMissing'])
        <a class="portal-button" href="{{ \App\Filament\Company\Pages\Rochi\AttendancePage::getUrl() }}">{{ ! $day['in'] ? 'Absen masuk' : (! $day['out'] ? 'Absen pulang' : 'Isi jurnal') }}</a>
    @endif
</section>
