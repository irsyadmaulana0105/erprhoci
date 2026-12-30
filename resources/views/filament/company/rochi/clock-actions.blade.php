<div
    class="clock-actions"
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
        @if ($trip)
            <p class="clock-trip"><strong>Dinas luar, {{ $trip->destination }}.</strong> {{ $trip->isPending() ? 'Menunggu persetujuan.' : 'Sudah disetujui.' }} Anda bisa absen dari luar kantor.</p>
        @endif
        @if ($this->tripAction->isVisible())
            <button type="button" class="clock-cancel" wire:click="mountAction('trip')">Dinas luar hari ini</button>
        @endif
        <p class="clock-note">@if ($places->isNotEmpty() && ! $trip)Absen hanya bisa di {{ $places->join(', ', ' atau ') }}. @endif Lokasi Anda dicatat hanya saat tombol ditekan.</p>
    </div>
    <div x-show="! secure" x-cloak class="clock-actions">
        <p>Lokasi hanya bisa dibaca di alamat https.</p>
        <a class="clock-button" x-bind:href="'https://' + location.hostname + location.pathname">Buka lewat https</a>
    </div>
    <p role="alert" class="clock-problem" x-show="problem" x-cloak x-text="problem"></p>
</div>
