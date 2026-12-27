@extends('rochi.public.layout')

@section('title', $offering->name . ', ' . $company->name)
@section('description', \Illuminate\Support\Str::limit($offering->description ?? $offering->name, 150))

@section('content')
    @php
        $message = "Halo {$company->name}, saya ingin menanyakan {$offering->name}.";
        $whatsapp = $profile->whatsapp ? preg_replace(['/\D/', '/^0/'], ['', '62'], $profile->whatsapp) : null;
    @endphp
    <div class="wrap page">
        <p><a href="{{ route('portal.catalog') }}">Kembali ke katalog</a></p>
        <article class="offering">
            <div class="offering-photo">
                @include('rochi.public.photo', ['path' => $offering->image, 'alt' => $offering->name, 'width' => 960, 'height' => 720, 'eager' => true])
            </div>
            <div>
                <h1>{{ $offering->name }}</h1>
                @if ($offering->category)
                    <p class="offering-meta">{{ $offering->category }}</p>
                @endif
                <p class="offering-price">@include('rochi.public.price')</p>
                @if ($offering->description)
                    <div class="prose">{!! nl2br(e($offering->description)) !!}</div>
                @endif
                <p class="actions">
                    @if ($whatsapp)
                        <a class="button" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode($message) }}">Tanya lewat WhatsApp</a>
                    @elseif ($profile->email)
                        <a class="button" href="mailto:{{ $profile->email }}?subject={{ rawurlencode('Pertanyaan: ' . $offering->name) }}&body={{ rawurlencode($message) }}">Tanya lewat email</a>
                    @else
                        <a class="button" href="#kontak">Lihat kontak kami</a>
                    @endif
                </p>
            </div>
        </article>
    </div>
@endsection
