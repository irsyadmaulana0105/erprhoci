@php($reading = $this->employeeReading)

<div class="grid gap-4 text-sm">
    <p wire:loading.delay wire:target="_finishUpload" role="status" class="text-gray-600 dark:text-gray-400">Membaca foto. Biasanya perlu beberapa detik.</p>

    @if ($reading)
        <div role="status" class="grid gap-3">
            @if ($reading['problem'])
                <p class="font-medium text-danger-700 dark:text-danger-400">{{ $reading['problem'] }}</p>
            @else
                <p class="font-medium text-gray-950 dark:text-white">Belum ada yang tersimpan. Cocokkan hasil ini, lalu betulkan di isian di bawah kalau ada yang salah.</p>

                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    @foreach ($reading['rows'] as $row)
                        <div class="min-w-0">
                            <dt class="text-gray-600 dark:text-gray-400">{{ $row['label'] }}</dt>
                            <dd class="font-medium text-gray-950 [overflow-wrap:anywhere] dark:text-white">{{ $row['value'] }}</dd>
                            @if ($row['note'])
                                <dd class="text-warning-700 dark:text-warning-400">{{ $row['note'] }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>

                @if ($reading['missing'])
                    <p class="text-gray-600 dark:text-gray-400">Tidak terbaca, isi sendiri: {{ implode(', ', $reading['missing']) }}.</p>
                @endif

                @if ($reading['several'])
                    <p class="font-medium text-warning-700 dark:text-warning-400">Sepertinya ada data lebih dari satu orang. Yang dipakai hanya yang pertama.</p>
                @endif
            @endif
        </div>
    @endif
</div>
