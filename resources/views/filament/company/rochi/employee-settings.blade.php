<x-filament-panels::page>
    <x-filament-panels::form wire:submit="save" class="max-w-3xl">
        {{ $this->form }}

        <div><x-filament::button type="submit" size="lg">Simpan pengaturan</x-filament::button></div>
    </x-filament-panels::form>
</x-filament-panels::page>
