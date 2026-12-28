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
            @foreach (array_keys($letter->items) as $index)
                @include('rochi.print.row')
            @endforeach
            @foreach ($letter->totals as $row)
                <tr @class(['total' => $row['strong'], 'subtotal' => ! $row['strong']])>
                    <td colspan="{{ $span }}" class="number">{{ $letter->text("total_{$row['key']}") }}</td>
                    <td class="number">{{ $row['strong'] ? $letter->mark('total', $row['value']) : $row['value'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if ($letter->isEditing)
    <template id="new-row">@include('rochi.print.row', ['index' => 'new'])</template>
@endif
