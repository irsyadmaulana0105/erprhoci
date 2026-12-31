<x-filament-widgets::widget>
    <dl class="list-summary">
        @foreach ($groups as $label => $group)
            <div>
                <dt>{{ $label }}</dt>
                <dd><strong>{{ $group['count'] }}</strong>@if ($group['count']), {{ $group['total'] }}@endif</dd>
            </div>
        @endforeach
    </dl>
</x-filament-widgets::widget>
