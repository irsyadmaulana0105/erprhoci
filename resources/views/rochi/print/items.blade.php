@php
    $withCode = $letter->type !== 'penawaran' && ($letter->isEditing || collect($letter->items)->contains(static fn (array $item) => filled($item['code'] ?? null)));
    $withPrice = $letter->totals !== [];
    $withDetail = $letter->type !== 'surat-jalan';
    $span = 5 + ($withCode ? 1 : 0);
@endphp
<div class="scroll">
    <table class="items">
        <thead>
            <tr>
                <th scope="col">{{ $letter->text('col_number') }}</th>
                @if ($withCode)<th scope="col" class="code">{{ $letter->text('col_code') }}</th>@endif
                <th scope="col" class="wide">{{ $letter->text('col_item') }}</th>
                <th scope="col" class="center">{{ $letter->text('col_quantity') }}</th>
                <th scope="col" class="center">{{ $letter->text('col_unit') }}</th>
                @if ($withPrice)
                    <th scope="col" class="number">{{ $letter->text('col_price') }}</th>
                    <th scope="col" class="number">{{ $letter->text('col_total') }}</th>
                @else
                    <th scope="col">{{ $letter->text('col_condition') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($letter->items as $item)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    @if ($withCode)<td class="code">{{ $letter->item($loop->index, 'code') }}</td>@endif
                    <td>
                        <strong>{{ $letter->item($loop->index, 'name') }}</strong>
                        @if ($withDetail && ($letter->isEditing || filled($item['detail'] ?? null)))<small>{{ $letter->item($loop->index, 'detail') }}</small>@endif
                    </td>
                    <td class="center">{{ $letter->item($loop->index, 'quantity') }}</td>
                    <td class="center">{{ $letter->item($loop->index, 'unit') }}</td>
                    @if ($withPrice)
                        <td class="number">{{ $letter->item($loop->index, 'price') }}</td>
                        <td class="number">{{ $item['total'] }}</td>
                    @else
                        <td>{{ $letter->item($loop->index, 'condition') }}</td>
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
