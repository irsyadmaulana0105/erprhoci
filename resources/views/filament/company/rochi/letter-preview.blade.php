<iframe
    src="{{ route('rochi.print.quotation', ['id' => $getRecord()->id, 'pratinjau' => 1]) }}"
    title="Pratinjau surat penawaran {{ $getRecord()->estimate_number }}"
    class="h-[70rem] w-full rounded-lg bg-white ring-1 ring-gray-950/10 dark:ring-white/20"
    loading="lazy"
></iframe>
