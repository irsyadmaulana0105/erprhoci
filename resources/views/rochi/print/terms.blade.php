<div class="notes">
    <h2>{{ $letter->text('terms_title') }}</h2>
    <ul>
        @foreach (range(1, $count) as $number)
            @if ($letter->isEditing || filled($letter->rawText("term_{$number}")))
                <li><b>{{ $letter->text("term_{$number}_label") }}</b> {{ $letter->text("term_{$number}") }}</li>
            @endif
        @endforeach
    </ul>
</div>
