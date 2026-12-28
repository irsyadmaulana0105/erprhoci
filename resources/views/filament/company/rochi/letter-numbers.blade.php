@if ($rows === [])
    <p class="text-sm text-gray-600 dark:text-gray-300">Belum ada nomor yang dipakai. Surat pertama akan memakai nomor 001.</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-gray-950 dark:text-white">
            <thead>
                <tr class="border-b border-gray-300 dark:border-gray-600">
                    <th scope="col" class="py-2 pe-4 text-start font-semibold">Nomor</th>
                    <th scope="col" class="px-4 py-2 text-start font-semibold">Tujuan</th>
                    <th scope="col" class="px-4 py-2 text-start font-semibold">Status</th>
                    <th scope="col" class="py-2 ps-4 text-end font-semibold"><span class="sr-only">Tindakan</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <td class="whitespace-nowrap py-2 pe-4 font-medium">{{ $row['number'] }}</td>
                        <td class="px-4 py-2">{{ $row['party'] ?? 'Belum diisi' }}</td>
                        <td class="px-4 py-2">
                            <x-filament::badge :color="$row['isLocked'] ? 'success' : 'warning'">{{ $row['isLocked'] ? 'Terkirim' : 'Draf' }}</x-filament::badge>
                        </td>
                        <td class="py-2 ps-4 text-end">
                            <x-filament::link :href="$row['url']" target="_blank">{{ $row['isLocked'] ? 'Lihat' : 'Ubah' }}<span class="sr-only"> {{ $row['number'] }}</span></x-filament::link>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
