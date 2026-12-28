@php
    $contactNumber = $profile->whatsapp ? preg_replace(['/\D/', '/^0/'], ['', '62'], $profile->whatsapp) : null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <meta name="description" content="@yield('description', $profile->tagline ?? $company->name)">
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    @vite('resources/css/portal.css')
</head>
<body>
    <a class="skip-link" href="#isi">Langsung ke isi</a>
    @unless ($profile->is_public)
        <p class="draft">Pratinjau. Halaman ini belum bisa dilihat pengunjung.</p>
    @endunless
    <header class="site-header">
        <div class="wrap">
            <a class="brand" href="{{ route('portal.home') }}">
                @if ($profile->hasWideLogo())
                    <img class="wide" src="{{ $profile->logo_url }}" alt="{{ $company->name }}" width="130" height="48">
                @else
                    @if ($profile->logo)
                        <img src="{{ $profile->logo_url }}" alt="" width="40" height="40">
                    @endif
                    <span>{{ $company->name }}</span>
                @endif
            </a>
            <nav aria-label="Menu utama">
                @if ($profile->services)
                    <a href="#layanan">Layanan</a>
                @endif
                @if ($profile->certifications)
                    <a href="#sertifikat">Sertifikat</a>
                @endif
                <a href="#kontak">Kontak</a>
                <a href="{{ url('/company') }}">Masuk tim</a>
            </nav>
        </div>
    </header>
    <main id="isi" tabindex="-1">
        @yield('content')
    </main>
    <footer class="site-footer" id="kontak">
        <div class="wrap">
            <h2 class="ruled">Kontak {{ $company->name }}</h2>
            <address>
                @if ($profile->offices)
                    @include('rochi.public.points', ['points' => $profile->lines('offices')])
                @elseif ($address && ! $address->isIncomplete())
                    <p>{!! implode('<br>', array_map(e(...), $address->address_string)) !!}</p>
                @endif
                <ul>
                    @if ($contactNumber)
                        <li>WhatsApp <a href="https://wa.me/{{ $contactNumber }}">{{ $profile->whatsapp }}</a></li>
                    @endif
                    @if ($profile->phone_number)
                        <li>Telepon <a href="tel:{{ preg_replace('/[^\d+]/', '', $profile->phone_number) }}">{{ $profile->phone_number }}</a></li>
                    @endif
                    @if ($profile->email)
                        <li>Email <a href="mailto:{{ $profile->email }}">{{ $profile->email }}</a></li>
                    @endif
                    @if ($profile->instagram)
                        <li>Instagram <a href="https://www.instagram.com/{{ $profile->instagram }}">{{ '@' . $profile->instagram }}</a></li>
                    @endif
                </ul>
            </address>
        </div>
    </footer>
</body>
</html>
