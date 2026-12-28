@extends('rochi.print.kertas')
@section('title', 'QR absen ' . $company->name)
@section('content')
    <style>
        .poster { display: grid; justify-items: center; gap: 8mm; text-align: center; }
        .poster h1 { font-size: 34pt; line-height: 1.1; color: var(--blue); }
        .poster svg { display: block; width: min(100%, 100mm); height: auto; }
        .poster .address { font-size: 16pt; font-weight: 700; overflow-wrap: anywhere; }
        .poster ol { margin: 0; padding-left: 1.4em; text-align: left; font-size: 14pt; line-height: 1.6; }
    </style>
    <div class="poster">
        <h1>Absen di sini</h1>
        <div role="img" aria-label="Kode QR menuju {{ $url }}">{!! $qr !!}</div>
        <p class="address">{{ Str::after($url, '://') }}</p>
        <ol>
            <li>Sambungkan HP ke Wi-Fi kantor.</li>
            <li>Pindai kode ini dengan kamera HP.</li>
            <li>Masuk dengan email atau nomor telepon Anda.</li>
            <li>Izinkan lokasi, lalu tekan tombol absen.</li>
        </ol>
    </div>
@endsection
