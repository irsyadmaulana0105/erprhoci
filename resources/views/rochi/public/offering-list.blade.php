<ul class="offerings">
    @foreach ($offerings as $offering)
        <li>
            <a href="{{ route('portal.offering', $offering->id) }}">
                @include('rochi.public.photo', ['path' => $offering->image, 'alt' => '', 'width' => 480, 'height' => 360])
                <span class="offering-name">{{ $offering->name }}</span>
            </a>
            @if ($offering->category)
                <span class="offering-meta">{{ $offering->category }}</span>
            @endif
            <span class="offering-price">@include('rochi.public.price')</span>
        </li>
    @endforeach
</ul>
