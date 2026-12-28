@extends('rochi.print.layout')

@section('title', 'Surat jalan')

@php
    $contact = ['recipient' => 'UP / Penerima', 'phone' => 'Telp / WA', 'department' => 'Departemen / Area'];
    $reference = ['client_po_number' => 'No. PO Client', 'project' => 'No. Kontrak / Proyek', 'quotation' => 'No. Penawaran', 'shipping_method' => 'Metode Pengiriman', 'driver' => 'Nama Pengemudi / Ekspedisi', 'vehicle' => 'No. Polisi'];
@endphp

@section('content')
    <div class="title">
        <h1>{{ $letter->text('title') }}</h1>
        <dl>
            <dt>No. Surat Jalan:</dt><dd>{{ $letter->mark('number') }}</dd>
            <dt>Tanggal Kirim:</dt><dd>{{ $letter->mark('date') }}</dd>
        </dl>
    </div>
    @include('rochi.print.blocks', ['contact' => $contact, 'reference' => $reference])
    <p class="justify">{{ $letter->text('opening') }}</p>

    @include('rochi.print.items')

    @if ($letter->shows('notes'))
        <div class="notes"><h2>Catatan:</h2><p>{{ $letter->mark('notes') }}</p></div>
    @endif
    @include('rochi.print.terms', ['count' => 3])
    <div class="signatures">
        <div>
            <p class="heading">{{ $letter->text('receiver_sign') }}<br>{{ $letter->value('party') }}</p>
            <p class="signature"><strong>{{ $letter->record->received_by }}</strong>{{ $letter->text('receiver_sign_foot') }}<br>Tgl. Terima: ____/____/{{ $letter->record->date?->year }}</p>
        </div>
        <div>
            <p class="heading">{{ $letter->text('driver_sign') }}<br>{{ $letter->value('shipping_method') ?? 'Ekspedisi / Logistik' }}</p>
            <p class="signature"><strong>{{ $letter->value('driver') }}</strong>{{ $letter->text('driver_sign_foot') }}</p>
        </div>
        <div>
            <p class="heading">{{ $letter->text('sender_sign') }}<br>{{ mb_strtoupper($letter->company->name) }}</p>
            @include('rochi.print.signature', ['key' => 'delivery'])
        </div>
    </div>
@endsection
