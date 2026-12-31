<ul class="portal-todo">
    @foreach ($items as $item)
        <li>
            <a href="{{ $item['url'] }}">
                <strong>{{ $item['title'] }}</strong>
                <b @class(['is-late' => $item['isLate']])>{{ $item['isLate'] ? 'Terlambat' : $item['label'] }}</b>
                <span class="portal-small">{{ $item['isLate'] ? "{$item['label']}. " : '' }}{{ $item['detail'] }}</span>
            </a>
        </li>
    @endforeach
</ul>
