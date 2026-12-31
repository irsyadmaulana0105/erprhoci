<x-filament-panels::page>
    <p class="max-w-prose text-gray-700 dark:text-gray-300">{{ $intro }}</p>

    <x-filament::tabs label="Status tugas">
        @foreach ($tabs as $key => [$label, $count])
            <x-filament::tabs.item :active="$status === $key" wire:click="$set('status', '{{ $key }}')">{{ $label }} ({{ $count }})</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
