<ul class="points">
    @foreach ($points as $point)
        <li>
            <strong>{{ $point['title'] }}</strong>
            @if ($point['text'])
                <span>{{ $point['text'] }}</span>
            @endif
        </li>
    @endforeach
</ul>
