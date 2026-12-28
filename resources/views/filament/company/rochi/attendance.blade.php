<x-filament-panels::page>
    <section
        aria-labelledby="clock-heading"
        class="border-y border-gray-300 py-6 dark:border-gray-700"
        x-data="{
            busy: false,
            problem: '',
            secure: window.isSecureContext,
            offset: {{ $now->getTimestampMs() }} - Date.now(),
            clock: '{{ $now->format('H:i:s') }}',
            timer: null,
            init() {
                const format = new Intl.DateTimeFormat('en-GB', { timeZone: @js($now->timezoneName), timeStyle: 'medium' })
                this.timer = setInterval(() => this.clock = format.format(Date.now() + this.offset), 1000)
            },
            destroy() { clearInterval(this.timer) },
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
        <h2 id="clock-heading" class="text-sm text-gray-700 dark:text-gray-300">{{ $now->locale('id')->translatedFormat('l, j F Y') }}</h2>
        <p class="mt-1 text-5xl font-semibold tabular-nums text-gray-950 dark:text-white" x-text="clock" wire:ignore>{{ $now->format('H:i:s') }}</p>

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

    {{ $this->table }}
</x-filament-panels::page>
