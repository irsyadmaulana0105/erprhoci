<div class="blocks">
    <section>
        <h2>{{ $letter->text('party_title') }}</h2>
        <p><strong>{{ $letter->mark('party') }}</strong></p>
        @if ($letter->shows('address') || $letter->type === 'surat-jalan')<p>{{ $letter->mark('address') }}</p>@endif
        @foreach ($contact as $key)
            @if ($letter->shows($key))<p><b>{{ $letter->text("tag_{$key}") }}</b> {{ $letter->mark($key) }}</p>@endif
        @endforeach
    </section>
    @if (collect($reference)->contains(fn (string $key) => $letter->shows($key)))
        <section>
            <h2>{{ $letter->text('order_title') }}</h2>
            @foreach ($reference as $key)
                @if ($letter->shows($key))<p><b>{{ $letter->text("tag_{$key}") }}</b> {{ $letter->mark($key) }}</p>@endif
            @endforeach
        </section>
    @endif
</div>
