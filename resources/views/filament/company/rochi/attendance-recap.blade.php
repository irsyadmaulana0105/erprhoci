<x-filament-panels::page>
    <p class="max-w-prose text-gray-700 dark:text-gray-300">
        @if ($total === 0)
            Belum ada orang di kelompok ini. Superadmin menambahkannya di menu Data karyawan, dengan status {{ $label }} dan akses ke Aplikasi karyawan.
        @elseif ($missing->isEmpty())
            Hari ini {{ $total }} orang sudah absen masuk semua.
        @else
            Hari ini {{ $total - $missing->count() }} dari {{ $total }} orang sudah absen masuk. Belum: {{ $missing->join(', ') }}.
        @endif
    </p>

    {{ $this->table }}
</x-filament-panels::page>
