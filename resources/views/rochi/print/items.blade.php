@php
    $withCode = collect($letter->items)->contains(static fn (array $item) => filled($item['code'] ?? null));
    $withPrice = $letter->totals !== [];
    $span = 5 + ($withCode ? 1 : 0);
@endphp
<div class="scroll">
    <table class="items">
        <thead>
            <tr>
                <th scope="col">No.</th>
                @if ($withCode)<th scope="col" class="code">{{ $withPrice ? 'Kode / Tipe' : 'Kode / Part No.' }}</th>@endif
                <th scope="col" class="wide">{{ $withPrice ? 'Deskripsi Barang / Jasa & Spesifikasi' : 'Nama Barang & Spesifikasi' }}</th>
                <th scope="col" class="center">Qty</th>
                <th scope="col" class="center">Satuan</th>
                @if ($withPrice)
                    <th scope="col" class="number">Harga Satuan</th>
                    <th scope="col" class="number">Total Harga</th>
                @else
                    <th scope="col">Keterangan / Kondisi</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($letter->items as $item)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    @if ($withCode)<td class="code">{{ $item['code'] ?? '' }}</td>@endif
                    <td>
                        @if ($item['detail'] ?? null)<strong>{{ $letter->mark("item-{$loop->iteration}", $item['name']) }}</strong>@else{{ $letter->mark("item-{$loop->iteration}", $item['name']) }}@endif
                        @if ($item['detail'] ?? null)<small>{{ $item['detail'] }}</small>@endif
                    </td>
                    <td class="center">{{ $item['quantity'] }}</td>
                    <td class="center">{{ $item['unit'] }}</td>
                    @if ($withPrice)
                        <td class="number">{{ $item['price'] }}</td>
                        <td class="number">{{ $item['total'] }}</td>
                    @else
                        <td>{{ $item['condition'] ?? '' }}</td>
                    @endif
                </tr>
            @endforeach
            @foreach ($letter->totals as $row)
                <tr @class(['total' => $row['strong'], 'subtotal' => ! $row['strong']])>
                    <td colspan="{{ $span }}" class="number">{{ $row['label'] }}</td>
                    <td class="number">{{ $row['strong'] ? $letter->mark('total', $row['value']) : $row['value'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
