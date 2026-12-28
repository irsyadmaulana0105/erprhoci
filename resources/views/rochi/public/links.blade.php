@foreach (['services' => ['layanan', 'Layanan'], 'about' => ['tentang', 'Tentang'], 'clients' => ['klien', 'Klien'], 'certifications' => ['sertifikat', 'Sertifikat']] as $attribute => [$anchor, $label])
    @if ($profile->$attribute)
        <a href="#{{ $anchor }}">{{ $label }}</a>
    @endif
@endforeach
<a href="#kontak">Kontak</a>
