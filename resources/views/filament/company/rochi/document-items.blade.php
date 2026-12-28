@php($record = $getRecord())

<div class="overflow-x-auto">
    <table class="w-full text-sm text-gray-950 dark:text-white">
        <thead>
            <tr class="border-b border-gray-300 text-start dark:border-gray-600">
                <th scope="col" class="py-2 pe-4 text-start font-semibold">Nama barang</th>
                <th scope="col" class="px-4 py-2 text-end font-semibold">Jumlah</th>
                @if ($withPrice)
                    <th scope="col" class="px-4 py-2 text-end font-semibold">Harga satuan</th>
                    <th scope="col" class="py-2 ps-4 text-end font-semibold">Jumlah harga</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($record->items as $item)
                <tr class="border-b border-gray-200 dark:border-gray-700">
                    <td class="py-2 pe-4">{{ $item->description }}@if (filled($item->specification))<span class="block text-gray-600 dark:text-gray-300">{!! nl2br(e($item->specification)) !!}</span>@endif</td>
                    <td class="whitespace-nowrap px-4 py-2 text-end tabular-nums">{{ \App\Support\Quantity::format($item->quantity, $item->unit) }}</td>
                    @if ($withPrice)
                        <td class="whitespace-nowrap px-4 py-2 text-end tabular-nums">{{ \App\Utilities\Currency\CurrencyConverter::formatCentsToMoney($item->unit_price, $record->currency_code) }}</td>
                        <td class="whitespace-nowrap py-2 ps-4 text-end tabular-nums">{{ \App\Utilities\Currency\CurrencyConverter::formatCentsToMoney($item->amount(), $record->currency_code) }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
