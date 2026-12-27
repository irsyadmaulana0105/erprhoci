@extends('rochi.print.layout')

@section('title', 'Penawaran')

@php
    $city = preg_replace('/^(?:kab\.|kabupaten|kota(?:\s+adm(?:\.|inistrasi))?)\s+/i', '', (string) $letter->company->profile?->address?->city);
    $party = $letter->value('party');
    $brand = $letter->company->name;
    $signatory = $letter->signatory('quotation');
    $profile = $letter->company->profile;
    $contacts = array_filter([$profile?->email ? "email {$profile->email}" : null, $profile?->whatsapp ? "WhatsApp {$profile->whatsapp}" : null]);
    $notes = [
        'validity' => 'Masa Berlaku Penawaran',
        'lead_time' => 'Waktu Pengerjaan / Pengiriman (Lead Time)',
        'payment_scheme' => 'Skema Pembayaran (Term of Payment)',
        'delivery_terms' => 'Kondisi Pengiriman & Pajak',
        'warranty' => 'Garansi & Layanan Purna Jual',
    ];
@endphp

@section('content')
    <h1 class="sr-only">Surat penawaran {{ $letter->value('number') }}</h1>
    <p class="right">{{ $city ? "{$city}, " : '' }}{{ $letter->mark('date') }}</p>
    <dl class="meta">
        <dt>Nomor</dt><dd>: {{ $letter->mark('number') }}</dd>
        @if ($letter->value('reference'))
            <dt>Referensi</dt><dd>: {{ $letter->mark('reference') }}</dd>
        @endif
        <dt>Perihal</dt><dd>: {{ $letter->mark('subject') }}</dd>
    </dl>
    <div class="recipient">
        <p>Kepada Yth.</p>
        @if ($letter->value('attention'))<p>{{ $letter->mark('attention') }}</p>@endif
        <p><strong>{{ $letter->mark('party') }}</strong></p>
        @if ($letter->value('address'))<p>{{ $letter->mark('address') }}</p>@endif
        <p>di Tempat</p>
    </div>
    <p>Dengan hormat,</p>
    <p class="justify">Menindaklanjuti permintaan penawaran dari {{ $party ?? 'Bapak/Ibu' }}, bersama ini kami dari {{ $brand }} mengajukan penawaran harga dengan rincian sebagai berikut:</p>

    @include('rochi.print.items')

    @if (collect(array_keys($notes))->contains(fn ($key) => $letter->value($key)) || $letter->value('terms'))
        <div class="notes">
            <h2>Note:</h2>
            <ul>
                @foreach ($notes as $key => $label)
                    @if ($letter->value($key))
                        <li><b>{{ $label }}:</b> {{ $letter->mark($key) }}</li>
                    @endif
                @endforeach
                @if ($letter->value('terms'))
                    <li>{{ $letter->mark('terms') }}</li>
                @endif
            </ul>
        </div>
    @endif
    <div class="closing">
        <p class="justify">Demikian surat penawaran harga ini kami sampaikan. @if ($contacts) Apabila Bapak/Ibu memerlukan informasi teknis lebih lanjut atau diskusi penyesuaian spesifikasi, silakan menghubungi tim kami melalui {{ implode(' atau ', $contacts) }}. @endif Atas perhatian dan kepercayaan Bapak/Ibu, kami ucapkan terima kasih.</p>
        <div class="signatures single">
            <div>
                <p>Hormat kami,<br><strong>{{ mb_strtoupper($brand) }}</strong></p>
                <p class="signature"><strong>@if ($signatory['name']){{ $letter->mark('quotation', $signatory['name']) }}@endif</strong>{{ $signatory['title'] }}</p>
            </div>
        </div>
    </div>
@endsection
