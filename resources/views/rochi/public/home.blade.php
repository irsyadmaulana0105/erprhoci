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
                    <a class="button" href="#kontak">Hubungi kami</a>
                    @if ($profile->email)
                        <a class="button button-quiet" href="mailto:{{ $profile->email }}?subject={{ rawurlencode('Permintaan katalog ' . $company->name) }}">Minta katalog lewat email</a>
                    @endif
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
        <section class="services" id="layanan">
            <div class="wrap">
                <h2 class="ruled">Yang kami kerjakan</h2>
                @include('rochi.public.points', ['points' => $profile->lines('services')])
            </div>
        </section>
    @endif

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
        <section class="services certifications" id="sertifikat">
            <div class="wrap">
                <h2 class="ruled">Sertifikat dan izin</h2>
                @include('rochi.public.points', ['points' => $profile->lines('certifications')])
            </div>
        </section>
    @endif
@endsection
