@php
    use App\Enums\Rochi\MemberType;
    use App\Filament\Company\Pages\Rochi\AttendanceHistory;

    $minute = round(($now->hour * 60 + $now->minute) / 14.4, 2);
@endphp

<div class="clock">
    <section class="portal-card portal-shift clock-card" aria-labelledby="clock-heading">
        <h2 id="clock-heading" class="sr-only">Absen hari ini</h2>

        {{-- Lingkaran 24 jam: busur untuk jam kerja yang sudah lewat, titik untuk jam sekarang. --}}
        <div class="clock-dial">
            <svg viewBox="0 0 240 240" aria-hidden="true" wire:key="dial-{{ $day['in'] }}-{{ $day['out'] }}">
                <circle class="clock-track" cx="120" cy="120" r="108" />
                @if ($day['from'] !== null)
                    <circle
                        class="clock-arc" cx="120" cy="120" r="108" pathLength="100"
                        transform="rotate({{ $day['from'] * 3.6 - 90 }} 120 120)"
                        stroke-dasharray="{{ max(0, ($day['until'] ?? $minute) - $day['from']) }} 100"
                        x-bind:stroke-dasharray="Math.max(0, ({{ $day['until'] ?? 'now' }}) - {{ $day['from'] }}) + ' 100'"
                    />
                @endif
                <circle class="clock-ticks" cx="120" cy="120" r="96" pathLength="24" transform="rotate(-90.3 120 120)" />
                @foreach (['00' => [120, 45], '06' => [200, 125], '12' => [120, 205], '18' => [40, 125]] as $label => [$x, $y])
                    <text x="{{ $x }}" y="{{ $y }}">{{ $label }}</text>
                @endforeach
                <circle class="clock-marker" cx="120" cy="12" r="9" transform="rotate({{ $minute * 3.6 }} 120 120)" x-bind:transform="`rotate(${now * 3.6} 120 120)`" />
            </svg>
            <div class="clock-now">
                <p class="clock-time"><span class="sr-only">Pukul </span><span wire:ignore x-text="clock">{{ $now->format('H:i') }}</span></p>
                @if ($workHours)
                    <p>Jam kerja<br>{{ implode(' - ', $workHours) }}</p>
                @endif
            </div>
        </div>

        <dl class="clock-pair">
            <div @class(['is-set' => $day['in']])><dt>{{ $day['isYesterday'] ? 'Masuk kemarin' : 'Masuk' }}</dt><dd>{{ $day['in'] ?? 'Belum' }}</dd></div>
            <div @class(['is-set' => $day['out']])><dt>Pulang</dt><dd>{{ $day['out'] ?? 'Belum' }}</dd></div>
        </dl>

        @if ($day['isYesterday'])
            <p class="clock-late">Anda belum absen pulang sejak kemarin. Absen pulang dulu, setelah itu Anda bisa absen masuk hari ini.</p>
        @endif

        @if ($day['late'])
            <p class="clock-late">{{ $day['late'] }}</p>
        @endif

        @if ($next)
            @include('filament.company.rochi.clock-actions')
        @else
            <p class="clock-done"><x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6 shrink-0" />Absen hari ini sudah lengkap.</p>
        @endif
    </section>

    <div class="clock-side">
        <section class="portal-card" aria-labelledby="week-heading">
            <div class="portal-card-head">
                <h2 id="week-heading">Minggu ini</h2>
                <a href="{{ AttendanceHistory::getUrl() }}">Lihat riwayat</a>
            </div>
            <ul class="clock-week">
                @foreach ($week as $row)
                    <li @if ($row['isToday']) aria-current="date" @endif>
                        <span>{{ $row['name'] }}</span>
                        <span>{{ $row['time'] ?? ($row['isToday'] ? 'Belum absen' : 'Tidak ada absen') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($type === MemberType::Intern && $day['in'])
            <section class="portal-card" aria-labelledby="journal-heading">
                <h2 id="journal-heading" class="text-lg font-semibold text-gray-950 dark:text-white">Jurnal MagangHub</h2>
                <p class="mt-1 max-w-prose text-gray-700 dark:text-gray-300">
                    {{ $journal ? 'Tersimpan di portal. Salin tiap bagian ke isian yang sama di situs MagangHub.' : 'Belum diisi. Tulis sebelum pulang, lalu salin ke situs MagangHub.' }}
                </p>

                @foreach ($journal as $label => $text)
                    <div class="mt-4 border-t border-gray-300 pt-4 dark:border-gray-700" x-data="{ copied: false }">
                        <div class="flex items-center justify-between gap-4">
                            <h3 class="font-medium text-gray-950 dark:text-white">{{ $label }}</h3>
                            <x-filament::button color="gray" size="sm" class="min-h-11" x-on:click="navigator.clipboard.writeText($refs.text.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                                <span x-text="copied ? 'Tersalin' : 'Salin'">Salin</span><span class="sr-only"> {{ $label }}</span>
                            </x-filament::button>
                        </div>
                        <p x-ref="text" class="mt-1 max-w-prose whitespace-pre-line text-gray-700 dark:text-gray-300">{{ $text }}</p>
                    </div>
                @endforeach

                <div class="mt-5">{{ $this->journalAction }}</div>
            </section>
        @endif
    </div>
</div>
