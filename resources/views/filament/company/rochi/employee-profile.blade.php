<x-filament-panels::page>
    <x-filament-panels::form wire:submit="save" class="max-w-xl">
        {{ $this->form }}

        <div><x-filament::button type="submit" size="lg">Simpan profil</x-filament::button></div>
    </x-filament-panels::form>
</x-filament-panels::page>
