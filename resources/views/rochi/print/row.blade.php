@php($item = $letter->items[$index] ?? [])
<tr data-row="{{ $index }}">
    <td class="center" data-number>{{ is_int($index) ? $index + 1 : '' }}</td>
    @if ($withCode)<td class="code">{{ $letter->item($index, 'code') }}</td>@endif
    <td>
        <strong>{{ $letter->item($index, 'name') }}</strong>
        @if ($withDetail && ($letter->isEditing || filled($item['detail'] ?? null)))<small>{{ $letter->item($index, 'detail') }}</small>@endif
    </td>
    <td class="center">{{ $letter->item($index, 'quantity') }}</td>
    <td class="center">{{ $letter->item($index, 'unit') }}</td>
    @if ($withPrice)
        <td class="number">{{ $letter->item($index, 'price') }}</td>
        <td class="number amount">{{ $item['total'] ?? '' }}</td>
    @else
        <td>{{ $letter->item($index, 'condition') }}</td>
    @endif
</tr>
