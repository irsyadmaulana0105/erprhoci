<x-filament-panels::page>
    {{ $this->table }}

    <x-filament::modal id="kata-sandi-sementara" width="lg" :close-by-clicking-away="false">
        <x-slot name="heading">Kata sandi sementara {{ $issued['name'] ?? '' }}</x-slot>
        <x-slot name="description">{{ ($issued['mailed'] ?? false) ? "Sudah dikirim ke {$issued['email']}. Kalau belum terlihat, minta orangnya memeriksa folder spam." : 'Kirim sekarang, karena kata sandi ini tidak bisa dilihat lagi setelah jendela ditutup.' }}</x-slot>

        @if ($issued)
            <div class="grid gap-4" x-data="{ copied: false, failed: false, async copy() { try { await navigator.clipboard.writeText(this.$refs.message.value); this.copied = true; this.failed = false } catch { this.$refs.message.select(); this.failed = true } } }">
                @if ($issued['failure'])
                    <p role="alert" class="rounded-lg bg-danger-50 px-4 py-3 text-sm text-danger-700 dark:bg-danger-400/10 dark:text-danger-400">Emailnya belum terkirim. {{ $issued['failure'] }} Kirim pesan di bawah ini sendiri, lalu periksa <a class="font-medium underline" href="{{ \App\Filament\Company\Pages\Rochi\EmailSettings::getUrl() }}">Pengiriman email</a>.</p>
                @endif

                <p class="select-all rounded-lg bg-gray-100 px-4 py-3 text-center text-2xl font-semibold tracking-wide text-gray-950 dark:bg-white/10 dark:text-white">{{ $issued['password'] }}</p>

                <label class="grid gap-2 text-sm font-medium text-gray-950 dark:text-white">
                    Pesan untuk karyawan
                    <textarea x-ref="message" readonly rows="10" class="w-full focus:border-primary-600 focus:ring-primary-600 rounded-lg border-gray-300 bg-white text-sm font-normal text-gray-950 dark:border-white/20 dark:bg-white/5 dark:text-white">{{ $issued['message'] }}</textarea>
                </label>

                <div class="flex flex-wrap gap-3">
                    @if ($issued['whatsapp'])
                        <x-filament::button tag="a" size="lg" :href="$issued['whatsapp']" target="_blank" rel="noopener noreferrer">Kirim lewat WhatsApp</x-filament::button>
                    @endif
                    <x-filament::button size="lg" color="gray" x-on:click="copy()">
                        <span x-text="copied ? 'Pesan tersalin' : 'Salin pesan'">Salin pesan</span>
                    </x-filament::button>
                    <x-filament::button size="lg" color="gray" wire:click="forgetIssued">Selesai</x-filament::button>
                </div>
                <p x-show="failed" x-cloak role="status" class="text-sm text-gray-600 dark:text-gray-400">Pesannya belum tersalin. Teksnya sudah ditandai, tinggal Anda salin.</p>
                @unless ($issued['mailed'] || $issued['failure'])
                    <p class="text-sm text-gray-600 dark:text-gray-400">Supaya pesan ini terkirim otomatis, aktifkan <a class="font-medium underline" href="{{ \App\Filament\Company\Pages\Rochi\EmailSettings::getUrl() }}">Pengiriman email</a>.</p>
                @endunless
            </div>
        @endif
    </x-filament::modal>
</x-filament-panels::page>
