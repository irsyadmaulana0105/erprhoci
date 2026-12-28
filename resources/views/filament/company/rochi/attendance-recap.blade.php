<x-filament-panels::page>
    <p class="max-w-prose text-gray-700 dark:text-gray-300">
        @if ($total === 0)
            Belum ada orang di kelompok ini. Superadmin menambahkannya di menu Data karyawan, dengan status {{ $label }} dan akses ke Aplikasi karyawan.
        @elseif ($missing->isEmpty() && $away->isEmpty())
            Hari ini {{ $total }} orang sudah absen masuk semua.
        @else
            Hari ini {{ $total - $missing->count() - $away->count() }} dari {{ $total }} orang sudah absen masuk.@if ($missing->isNotEmpty()) Belum: {{ $missing->join(', ') }}.@endif @if ($away->isNotEmpty()) Sakit, izin, atau cuti: {{ $away->join(', ') }}.@endif
        @endif
    </p>

    {{ $this->table }}
</x-filament-panels::page>
