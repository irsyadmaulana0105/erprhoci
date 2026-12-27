@php
    $summary = $this->readSummary;
    $groups = [
        ['title' => 'Terbaca', 'rows' => $summary['read'], 'icon' => 'heroicon-m-check-circle', 'color' => 'text-success-700 dark:text-success-400'],
        ['title' => 'Perlu dicek', 'rows' => $summary['check'], 'icon' => 'heroicon-m-exclamation-triangle', 'color' => 'text-warning-700 dark:text-warning-400'],
    ];
@endphp

<x-filament::section>
    <x-slot name="heading">Hasil baca dari {{ $summary['source'] }}</x-slot>
    <x-slot name="description">Belum ada yang tersimpan. Cocokkan dengan dokumen aslinya, lalu lengkapi isian di bawah.</x-slot>

    <div class="grid gap-6 text-sm md:grid-cols-2">
        @foreach ($groups as $group)
            @if ($group['rows'])
                <div class="min-w-0">
                    <h3 class="flex items-center gap-2 font-semibold {{ $group['color'] }}">
                        <x-filament::icon :icon="$group['icon']" class="h-5 w-5" aria-hidden="true" />
                        {{ $group['title'] }} ({{ count($group['rows']) }})
                    </h3>
                    <dl class="mt-3 space-y-2">
                        @foreach ($group['rows'] as $row)
                            <div>
                                <dt class="text-gray-600 dark:text-gray-400">{{ $row['label'] }}</dt>
                                <dd class="break-words font-medium text-gray-950 dark:text-white">{{ $row['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif
        @endforeach
    </div>

    @if ($this->newParty)
        <div class="mt-6">
            <x-filament::button type="button" color="gray" icon="heroicon-m-plus" wire:click="addPartyFromDocument" wire:loading.attr="disabled" wire:target="addPartyFromDocument">
                Tambahkan {{ $this->newParty['name'] }} ke daftar {{ $this->data && array_key_exists('vendor_id', $this->data) ? 'pemasok' : 'klien' }}
            </x-filament::button>
        </div>
    @endif

    @if ($this->missingTaxRate)
        <div class="mt-6">
            <x-filament::button type="button" color="gray" icon="heroicon-m-plus" wire:click="addTaxFromDocument" wire:loading.attr="disabled" wire:target="addTaxFromDocument">
                Tambahkan PPN {{ $this->missingTaxRate }}% dan hitung di penawaran ini
            </x-filament::button>
        </div>
    @endif

    @if ($summary['warnings'])
        <ul class="mt-6 list-disc space-y-1 ps-5 text-sm text-gray-950 dark:text-white">
            @foreach ($summary['warnings'] as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
    @endif

    @if ($summary['kept'])
        <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">Tidak diubah karena sudah terisi: {{ implode(', ', $summary['kept']) }}.</p>
    @endif

    @if ($summary['empty'])
        <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">Tidak terbaca: {{ implode(', ', $summary['empty']) }}.</p>
    @endif
</x-filament::section>
