@php($eager ??= false)
@if ($path)
    <img
        src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}"
        alt="{{ $alt }}"
        width="{{ $width }}"
        height="{{ $height }}"
        @if ($eager) fetchpriority="high" @else loading="lazy" @endif
    >
@else
    <span class="photo-empty" style="aspect-ratio: {{ $width }} / {{ $height }}">Foto belum diunggah</span>
@endif
