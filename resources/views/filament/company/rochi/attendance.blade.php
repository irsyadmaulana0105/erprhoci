@php
    use App\Enums\Rochi\MemberType;
    use App\Filament\Company\Pages\Rochi\AttendanceHistory;
@endphp

<x-filament-panels::page>
    <h1 class="sr-only">Absen</h1>
    <div class="portal clock" x-data="@include('filament.company.rochi.clock-data')">
        <section
            class="portal-card portal-shift clock-card"
            aria-labelledby="clock-heading"
        >
            <div class="clock-now">
                <h2 id="clock-heading">{{ $now->locale('id')->translatedFormat('l, j F Y') }}</h2>
                <p class="clock-time" wire:ignore x-text="clock">{{ $now->format('H:i') }}</p>
                <p>{{ $type->getLabel() }}@if ($hours), jam kerja {{ implode(' sampai ', $hours) }}@endif</p>
            </div>

            <dl class="clock-pair">
                <div @class(['is-set' => $inAt])><dt>Masuk</dt><dd>{{ $inAt ?? 'Belum' }}</dd></div>
                <div @class(['is-set' => $outAt])><dt>Pulang</dt><dd>{{ $outAt ?? 'Belum' }}</dd></div>
            </dl>

            @if ($day['late'])
                <p class="clock-late">{{ $day['late'] }}</p>
            @endif

            <div>@include('filament.company.rochi.day-line')</div>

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
                            <span>{{ $row['time'] ?? 'Tidak ada absen' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($type === MemberType::Intern && $inAt)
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
</x-filament-panels::page>
