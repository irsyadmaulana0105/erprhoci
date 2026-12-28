@php($letter = \App\Services\Rochi\Letter::for($getRecord()))
{{-- Kunci ikut status supaya surat terkunci begitu ditandai terkirim. --}}
<iframe
    wire:key="surat-{{ $letter->type }}-{{ $letter->record->id }}-{{ $letter->canBeEdited() ? 'ubah' : 'baca' }}-{{ $letter->hasLockedNumber() ? 'terkirim' : 'draf' }}"
    src="{{ $letter->printUrl(['pratinjau' => 1, 'ubah' => 1]) }}"
    title="Surat {{ $letter->value('number') }}"
    class="h-[85vh] w-full rounded-lg bg-white ring-1 ring-gray-950/10 dark:ring-white/20"
    loading="lazy"
></iframe>
