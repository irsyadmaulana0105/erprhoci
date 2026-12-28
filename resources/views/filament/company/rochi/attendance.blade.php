@php
    use App\Enums\Rochi\MemberType;
@endphp

<x-filament-panels::page>
    <section
        aria-labelledby="clock-heading"
        class="border-y border-gray-300 py-6 dark:border-gray-700"
        x-data="{
            busy: false,
            problem: '',
            secure: window.isSecureContext,
            send(side) {
                if (side === 'out' && ! confirm('Absen pulang sekarang? Setelah ini jamnya tidak bisa diubah.')) return
                this.problem = ''
                this.busy = true
                navigator.geolocation.getCurrentPosition(
                    async ({ coords }) => {
                        try { await $wire.clock(side, coords.latitude, coords.longitude, coords.accuracy) } finally { this.busy = false }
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
        <h2 id="clock-heading" class="text-sm text-gray-700 dark:text-gray-300">{{ $now->locale('id')->translatedFormat('l, j F Y') }}, {{ $type->getLabel() }}</h2>
        {{-- Jam berdiri sendiri supaya tidak ikut berhenti saat halaman diperbarui Livewire. --}}
        <p
            wire:ignore
            class="mt-1 text-5xl font-semibold tabular-nums text-gray-950 dark:text-white"
            x-data="{
                offset: {{ $now->getTimestampMs() }} - Date.now(),
                clock: '{{ $now->format('H:i:s') }}',
                timer: null,
                init() {
                    const format = new Intl.DateTimeFormat('en-GB', { timeZone: @js($now->timezoneName), timeStyle: 'medium' })
                    this.timer = setInterval(() => this.clock = format.format(Date.now() + this.offset), 1000)
                },
                destroy() { clearInterval(this.timer) },
            }"
            x-text="clock"
        >{{ $now->format('H:i:s') }}</p>

        <p class="mt-3 text-gray-700 dark:text-gray-300">
            @if ($next === 'in')
                Anda belum absen masuk hari ini.
            @elseif ($next === 'out')
                Masuk pukul {{ $inAt }}. Belum absen pulang.
            @else
                Masuk pukul {{ $inAt }}, pulang pukul {{ $outAt }}. Absen hari ini sudah lengkap.
            @endif
        </p>

        @if ($next)
            <div class="mt-5" x-show="secure">
                <x-filament::button size="xl" class="min-h-14 w-full sm:w-64" x-on:click="send('{{ $next }}')" x-bind:disabled="busy">
                    <span x-show="! busy">{{ $next === 'in' ? 'Absen masuk' : 'Absen pulang' }}</span>
                    <span x-show="busy" x-cloak>Membaca lokasi</span>
                </x-filament::button>
                <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">Lokasi Anda dicatat hanya saat tombol ditekan.</p>
            </div>
            <p x-show="! secure" x-cloak class="mt-5 max-w-prose text-gray-950 dark:text-white">
                Browser hanya mengizinkan lokasi di alamat https.
                <a class="font-medium text-primary-600 underline dark:text-primary-400" x-bind:href="'https://' + location.hostname + location.pathname">Buka halaman ini lewat https</a>,
                lalu masuk lagi.
            </p>
        @endif

        <p role="alert" x-show="problem" x-cloak x-text="problem" class="mt-4 max-w-prose font-medium text-danger-700 dark:text-danger-400"></p>
    </section>

    @if ($type === MemberType::Intern && $inAt)
        <section aria-labelledby="journal-heading">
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

    <p><a class="inline-flex min-h-11 items-center font-medium text-primary-600 underline underline-offset-4 dark:text-primary-400" href="{{ \App\Filament\Company\Pages\Rochi\AttendanceHistory::getUrl() }}">Lihat riwayat absen</a></p>
</x-filament-panels::page>
