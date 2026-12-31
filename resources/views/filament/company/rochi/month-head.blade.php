<div class="portal-month-head">
    <h2 id="month-heading" aria-live="polite">{{ $monthName }}</h2>
    <div class="no-print">
        @if ($canExport ?? false)
            <x-filament::button color="gray" class="min-h-11" wire:click="export">Unduh Excel</x-filament::button>
        @endif
        <x-filament::button color="gray" class="min-h-11" x-data="{}" x-on:click="window.print()">Cetak</x-filament::button>
        <x-filament::icon-button icon="heroicon-m-chevron-left" color="gray" size="lg" class="min-h-11 min-w-11" label="Bulan sebelumnya" wire:click="previousMonth" />
        <x-filament::icon-button icon="heroicon-m-chevron-right" color="gray" size="lg" class="min-h-11 min-w-11" label="Bulan berikutnya" wire:click="nextMonth" :disabled="! $hasNext" />
    </div>
</div>
