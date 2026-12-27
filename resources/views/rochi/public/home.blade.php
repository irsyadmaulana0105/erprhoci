@extends('rochi.public.layout')

@section('title', $company->name . ($profile->tagline ? ': ' . $profile->tagline : ''))

@section('content')
    <section class="intro">
        <div class="wrap">
            <div>
                <h1>{{ $company->name }}</h1>
                @if ($profile->tagline)
                    <p class="lead">{{ $profile->tagline }}</p>
                @endif
                <p class="actions">
                    <a class="button" href="{{ route('portal.catalog') }}">Lihat katalog</a>
                    <a class="button button-quiet" href="#kontak">Hubungi kami</a>
                </p>
            </div>
            <div class="intro-photo">
                @include('rochi.public.photo', ['path' => $profile->cover_image, 'alt' => 'Foto ' . $company->name, 'width' => 960, 'height' => 640, 'eager' => true])
            </div>
        </div>
    </section>

    @if ($profile->about)
        <section class="about">
            <div class="wrap">
                <h2 class="ruled">Tentang {{ $company->name }}</h2>
                <div class="prose">{!! nl2br(e($profile->about)) !!}</div>
            </div>
        </section>
    @endif

    @if ($profile->services)
        <section class="services">
            <div class="wrap">
                <h2 class="ruled">Yang kami kerjakan</h2>
                @include('rochi.public.points', ['points' => $profile->lines('services')])
            </div>
        </section>
    @endif

    <section class="latest">
        <div class="wrap">
            @if ($lines->count() > 1)
                <h2 class="ruled">Lini produk</h2>
                <ul class="offerings">
                    @foreach ($lines as $line)
                        <li>
                            <a href="{{ route('portal.catalog', ['kategori' => $line->category]) }}">
                                @include('rochi.public.photo', ['path' => $line->image, 'alt' => '', 'width' => 480, 'height' => 360])
                                <span class="offering-name">{{ $line->category }}</span>
                            </a>
                            <span class="offering-meta">{{ $line->total }} pilihan</span>
                        </li>
                    @endforeach
                </ul>
                <p><a href="{{ route('portal.catalog') }}">Buka semua isi katalog</a></p>
            @else
                <h2 class="ruled">Katalog terbaru</h2>
                @if ($offerings->isEmpty())
                    <p>Katalog sedang disiapkan. Untuk sementara, tanyakan barang atau jasa yang Anda cari lewat kontak di bawah.</p>
                @else
                    @include('rochi.public.offering-list')
                    <p><a href="{{ route('portal.catalog') }}">Buka semua isi katalog</a></p>
                @endif
            @endif
        </div>
    </section>

    @if ($profile->vision || $profile->mission)
        <section class="vision">
            <div class="wrap">
                @if ($profile->vision)
                    <h2 class="ruled">Visi</h2>
                    <p class="statement">{{ $profile->vision }}</p>
                @endif
                @if ($profile->mission)
                    <h2 class="ruled">Misi</h2>
                    @include('rochi.public.points', ['points' => $profile->lines('mission')])
                @endif
            </div>
        </section>
    @endif

    @if ($profile->values)
        <section class="services values">
            <div class="wrap">
                <h2 class="ruled">Nilai yang kami pegang</h2>
                @include('rochi.public.points', ['points' => $profile->lines('values')])
            </div>
        </section>
    @endif

    @if ($profile->clients || $profile->partners)
        <section class="names">
            <div class="wrap">
                @foreach (['clients' => 'Klien', 'partners' => 'Mitra'] as $attribute => $heading)
                    @if ($profile->$attribute)
                        <div>
                            <h2 class="ruled">{{ $heading }}</h2>
                            @include('rochi.public.points', ['points' => $profile->lines($attribute)])
                        </div>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    @if ($profile->certifications)
        <section class="services certifications">
            <div class="wrap">
                <h2 class="ruled">Sertifikat dan izin</h2>
                @include('rochi.public.points', ['points' => $profile->lines('certifications')])
            </div>
        </section>
    @endif
@endsection
