<div
    x-data="{
        busy: false,
        message: '',
        locate() {
            if (! window.isSecureContext) {
                this.message = 'Lokasi hanya bisa dibaca di alamat https.'
                return
            }
            this.busy = true
            this.message = ''
            navigator.geolocation.getCurrentPosition(
                ({ coords }) => {
                    this.busy = false
                    $wire.set('{{ $getContainer()->getStatePath() }}.latitude', Number(coords.latitude.toFixed(7)), false)
                    $wire.set('{{ $getContainer()->getStatePath() }}.longitude', Number(coords.longitude.toFixed(7)), false)
                    const meters = Math.round(coords.accuracy)
                    this.message = meters > 50
                        ? `Titik terisi, tapi bisa meleset ${meters} m. Ulangi dari HP di dekat jendela atau di luar ruangan.`
                        : `Titik terisi, ketelitiannya ${meters} m.`
                },
                (error) => {
                    this.busy = false
                    this.message = error.code === 1
                        ? 'Izin lokasi ditolak. Izinkan Lokasi di pengaturan browser, atau isi angkanya dari Google Maps.'
                        : 'Lokasi belum terbaca. Nyalakan GPS lalu coba lagi, atau isi angkanya dari Google Maps.'
                },
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
            )
        },
    }"
>
    <x-filament::button color="gray" icon="heroicon-m-map-pin" class="min-h-11" x-on:click="locate()" x-bind:disabled="busy">
        <span x-text="busy ? 'Membaca lokasi' : 'Pakai lokasi saya sekarang'">Pakai lokasi saya sekarang</span>
    </x-filament::button>
    <p role="status" class="mt-2 text-sm text-gray-700 dark:text-gray-300" x-show="message" x-cloak x-text="message"></p>
</div>
