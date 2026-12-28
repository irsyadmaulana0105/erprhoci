@extends('rochi.public.layout')

@section('title', $company->name . ($profile->tagline ? ': ' . $profile->tagline : ''))

@php
    $services = $profile->lines('services');
    $certifications = $profile->lines('certifications');
    $offices = $profile->lines('offices');
    $paragraphs = array_values(array_filter(array_map(trim(...), explode("\n", (string) $profile->about))));
    $ask = static fn (string $text): ?string => $whatsapp ? "https://wa.me/{$whatsapp}?text=" . rawurlencode($text) : null;
    $catalogMail = $profile->email ? "mailto:{$profile->email}?subject=" . rawurlencode('Permintaan katalog ' . $company->name) : null;
@endphp

@section('content')
    <section class="intro">
        <div class="wrap">
            <div class="intro-text">
                <h1>{{ $profile->tagline ?: $company->name }}</h1>
                @if ($profile->letter['legal_name'] ?? null)
                    <p class="legal">{{ $profile->letter['legal_name'] }}</p>
                @endif
                <p class="actions">
                    @if ($whatsapp)
                        <a class="button button-light" href="{{ $ask("Halo {$company->name}, saya ingin bertanya soal layanan.") }}" target="_blank" rel="noopener noreferrer">Tanya lewat WhatsApp</a>
                    @else
                        <a class="button button-light" href="#kontak">Lihat kontak</a>
                    @endif
                    @if ($catalogMail)
                        <a class="button button-line" href="{{ $catalogMail }}">Minta katalog lewat email</a>
                    @endif
                </p>
            </div>
            <div class="intro-photo">
                @if ($profile->cover_image)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($profile->cover_image) }}" alt="Foto {{ $company->name }}" width="960" height="720" fetchpriority="high">
                @endif
            </div>
        </div>
        @if (! $profile->cover_image && ! $profile->is_public)
            <p class="wrap photo-note">Foto utama belum diunggah. Pengunjung hanya melihat garisnya.</p>
        @endif
        @if ($certifications)
            <div class="wrap">
                <ul class="proof" aria-label="Sertifikat">
                    @foreach ($certifications as $certificate)
                        <li>{{ $certificate['title'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    @if ($services)
        <section class="services" id="layanan">
            <div class="wrap">
                <h2>Yang kami kerjakan</h2>
                <ul>
                    @foreach ($services as $service)
                        <li>
                            <h3>{{ $service['title'] }}</h3>
                            @if ($service['text'])
                                <p>{{ $service['text'] }}</p>
                            @endif
                            @if ($whatsapp)
                                <a href="{{ $ask("Halo {$company->name}, saya ingin bertanya soal {$service['title']}.") }}" target="_blank" rel="noopener noreferrer">Tanya layanan ini<span class="sr-only">: {{ $service['title'] }}</span></a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($paragraphs)
        <section class="about" id="tentang">
            <div class="wrap">
                <h2>Tentang kami</h2>
                <div>
                    @foreach ($paragraphs as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($profile->clients || $profile->partners)
        <section class="names" id="klien">
            <div class="wrap">
                @if ($profile->clients)
                    <div class="clients">
                        <h2>Klien</h2>
                        <ul>
                            @foreach ($profile->lines('clients') as $client)
                                <li>{{ $client['title'] }}@if ($client['text'])<span>{{ $client['text'] }}</span>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($profile->partners)
                    <div class="partners">
                        <h2>Mitra</h2>
                        <ul>
                            @foreach ($profile->lines('partners') as $partner)
                                <li>{{ $partner['title'] }}@if ($partner['text'])<span>{{ $partner['text'] }}</span>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if ($certifications)
        <section class="certificates" id="sertifikat">
            <div class="wrap">
                <h2>Sertifikat dan izin</h2>
                <dl>
                    @foreach ($certifications as $certificate)
                        <div>
                            <dt>{{ $certificate['title'] }}</dt>
                            @if ($certificate['text'])
                                <dd>{{ $certificate['text'] }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>
    @endif

    @if ($profile->vision || $profile->mission || $profile->values)
        <section class="vision">
            <div class="wrap">
                @if ($profile->vision)
                    <h2>Visi</h2>
                    <p class="statement">{{ $profile->vision }}</p>
                @endif
                <div class="beliefs">
                    @foreach (['mission' => 'Misi', 'values' => 'Nilai yang kami pegang'] as $attribute => $heading)
                        @if ($profile->$attribute)
                            <div>
                                <h2>{{ $heading }}</h2>
                                <dl>
                                    @foreach ($profile->lines($attribute) as $point)
                                        <div>
                                            <dt>{{ $point['title'] }}</dt>
                                            @if ($point['text'])
                                                <dd>{{ $point['text'] }}</dd>
                                            @endif
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="contact" id="kontak">
        <div class="wrap">
            <div>
                <h2>Hubungi kami</h2>
                <ul class="channels">
                    @if ($whatsapp)
                        <li><span>WhatsApp</span> <a href="{{ $ask("Halo {$company->name}, saya ingin bertanya soal layanan.") }}" target="_blank" rel="noopener noreferrer">{{ $profile->whatsapp }}</a></li>
                    @endif
                    @if ($profile->phone_number)
                        <li><span>Telepon</span> <a href="tel:{{ preg_replace('/[^\d+]/', '', $profile->phone_number) }}">{{ $profile->phone_number }}</a></li>
                    @endif
                    @if ($profile->email)
                        <li><span>Email</span> <a href="mailto:{{ $profile->email }}">{{ $profile->email }}</a></li>
                    @endif
                    @if ($profile->instagram)
                        <li><span>Instagram</span> <a href="https://www.instagram.com/{{ $profile->instagram }}" target="_blank" rel="noopener noreferrer">{{ '@' . $profile->instagram }}</a></li>
                    @endif
                </ul>
            </div>
            <address>
                @forelse ($offices as $office)
                    @php($place = $office['text'] ?? $office['title'])
                    <div>
                        <h3>{{ $office['text'] ? $office['title'] : 'Alamat' }}</h3>
                        <p>{{ $place }}</p>
                        <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($place) }}" target="_blank" rel="noopener noreferrer">Cari di Google Maps<span class="sr-only">: {{ $office['title'] }}</span></a>
                    </div>
                @empty
                    @if ($address && ! $address->isIncomplete())
                        <div>
                            <h3>Alamat</h3>
                            <p>{!! implode('<br>', array_map(e(...), $address->address_string)) !!}</p>
                        </div>
                    @endif
                @endforelse
            </address>
        </div>
    </section>
@endsection
