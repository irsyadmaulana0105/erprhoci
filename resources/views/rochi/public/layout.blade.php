<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <meta name="description" content="@yield('description', $profile->tagline ?? $company->name)">
    <meta name="theme-color" content="#ffffff">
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
                    <img src="{{ $profile->logo_url }}" alt="{{ $company->name }}" width="130" height="48">
                @else
                    @if ($profile->logo)
                        <img src="{{ $profile->logo_url }}" alt="" width="44" height="44">
                    @endif
                    <span>{{ $company->name }}</span>
                @endif
            </a>
            <nav class="links" aria-label="Menu utama">@include('rochi.public.links')</nav>
            <details class="menu">
                <summary>Menu</summary>
                <nav aria-label="Menu utama">@include('rochi.public.links')</nav>
            </details>
        </div>
    </header>
    <main id="isi" tabindex="-1">
        @yield('content')
    </main>
    <footer class="site-footer">
        <div class="wrap">
            <p>{{ $profile->letter['legal_name'] ?? $company->name }}</p>
            <a href="{{ url('/company') }}">Masuk untuk karyawan</a>
        </div>
    </footer>
    <script>
        const menu = document.querySelector('.menu')
        menu.addEventListener('click', (event) => event.target.closest('a') && (menu.open = false))
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false
                menu.querySelector('summary').focus()
            }
        })
    </script>
</body>
</html>
