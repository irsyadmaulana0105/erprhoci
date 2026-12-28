<x-filament-panels::page>
    <div class="portal">
        <section class="portal-card" aria-labelledby="month-heading">
            <div class="portal-month-head">
                <h2 id="month-heading" aria-live="polite">{{ $monthName }}</h2>
                <div>
                    <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" size="lg" class="min-h-11 min-w-11" label="Bulan sebelumnya" wire:click="previousMonth" />
                    <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" size="lg" class="min-h-11 min-w-11" label="Bulan berikutnya" wire:click="nextMonth" :disabled="! $hasNext" />
                </div>
            </div>

            <div class="portal-calendar">
                @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $name)
                    <span class="portal-weekday" aria-hidden="true">{{ $name }}</span>
                @endforeach
                @if ($blanks)
                    <span style="grid-column: span {{ $blanks }}" aria-hidden="true"></span>
                @endif
                @foreach ($days as $date)
                    <button
                        type="button"
                        wire:key="day-{{ $monthName }}-{{ $date['number'] }}"
                        wire:click="showDay({{ $date['number'] }})"
                        aria-pressed="{{ $date['isChosen'] ? 'true' : 'false' }}"
                        aria-label="{{ $date['name'] }}{{ $date['isToday'] ? ', hari ini' : '' }}: {{ $date['in'] ? "masuk {$date['in']}, " . ($date['out'] ? "pulang {$date['out']}" : 'belum absen pulang') : 'tidak ada absen' }}"
                        @class(['portal-date', 'is-present' => $date['in'], 'is-open' => $date['in'] && ! $date['out'], 'is-today' => $date['isToday']])
                    >
                        <strong>{{ $date['number'] }}</strong>
                        @if ($date['in'])
                            <span>{{ $date['in'] }}</span>
                            <span>{{ $date['out'] ?? 'belum' }}</span>
                        @endif
                    </button>
                @endforeach
            </div>
            <p class="portal-small">Angka di tanggal adalah jam masuk dan jam pulang. Tekan tanggalnya untuk melihat lokasi dan lama kerja di bawah.</p>
        </section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
