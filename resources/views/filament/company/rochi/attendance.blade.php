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
            x-data="{
                busy: false,
                asking: false,
                problem: '',
                secure: window.isSecureContext,
                send(side) {
                    this.problem = ''
                    this.busy = true
                    navigator.geolocation.getCurrentPosition(
                        async ({ coords }) => {
                            try { await $wire.clock(side, coords.latitude, coords.longitude, coords.accuracy) } finally { this.busy = this.asking = false }
                        },
                        (error) => {
                            this.busy = false
                            this.problem = error.code === 1
                                ? 'Izin lokasi ditolak. Buka pengaturan situs ini di browser, izinkan Lokasi, lalu tekan tombolnya lagi.'
                                : 'Lokasi belum terbaca. Nyalakan GPS, tunggu sebentar, lalu tekan tombolnya lagi.'
                        },
                        { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
                    )
                },
            }"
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
                <div x-show="secure" class="clock-actions" wire:key="clock-{{ $next }}">
                    @if ($next === 'in')
                        <button type="button" class="clock-button" x-on:click="send('in')" x-bind:disabled="busy">
                            <span x-show="! busy">Absen masuk</span>
                            <span x-show="busy" x-cloak>Membaca lokasi</span>
                        </button>
                    @else
                        <button type="button" class="clock-button" x-show="! asking" x-on:click="asking = true; $nextTick(() => $refs.sure.focus())">Absen pulang</button>
                        <div x-show="asking" x-cloak role="group" aria-labelledby="ask-heading" class="clock-actions" x-on:keydown.escape="asking = false">
                            <p id="ask-heading"><strong>Absen pulang sekarang?</strong> Setelah ini jamnya tidak bisa diubah.</p>
                            <button type="button" class="clock-button" x-ref="sure" x-on:click="send('out')" x-bind:disabled="busy">
                                <span x-show="! busy">Ya, absen pulang</span>
                                <span x-show="busy" x-cloak>Membaca lokasi</span>
                            </button>
                            <button type="button" class="clock-cancel" x-on:click="asking = false" x-bind:disabled="busy">Belum, kembali</button>
                        </div>
                    @endif
                    <p class="clock-note">@if ($places->isNotEmpty())Absen hanya bisa di {{ $places->join(', ', ' atau ') }}. @endif Lokasi Anda dicatat hanya saat tombol ditekan.</p>
                </div>
                <div x-show="! secure" x-cloak class="clock-actions">
                    <p>Lokasi hanya bisa dibaca di alamat https.</p>
                    <a class="clock-button" x-bind:href="'https://' + location.hostname + location.pathname">Buka lewat https</a>
                </div>
            @else
                <p class="clock-done"><x-filament::icon icon="heroicon-o-check-circle" class="h-6 w-6 shrink-0" />Absen hari ini sudah lengkap.</p>
            @endif

            <p role="alert" class="clock-problem" x-show="problem" x-cloak x-text="problem"></p>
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
