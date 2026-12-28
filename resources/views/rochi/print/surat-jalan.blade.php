@extends('rochi.print.layout')

@section('title', 'Surat jalan')

@php
    $contact = ['recipient', 'phone', 'department'];
    $reference = ['client_po_number', 'project', 'quotation', 'shipping_method', 'driver', 'vehicle'];
@endphp

@section('content')
    <div class="title">
        <h1>{{ $letter->text('title') }}</h1>
        <dl>
            <dt>{{ $letter->text('tag_number') }}</dt><dd>{{ $letter->mark('number') }}</dd>
            <dt>{{ $letter->text('tag_date') }}</dt><dd>{{ $letter->mark('date') }}</dd>
        </dl>
    </div>
    @include('rochi.print.blocks', ['contact' => $contact, 'reference' => $reference])
    <p class="justify">{{ $letter->text('opening') }}</p>

    @include('rochi.print.items')

    @if ($letter->shows('notes'))
        <div class="notes"><h2>{{ $letter->text('tag_notes') }}</h2><p>{{ $letter->mark('notes') }}</p></div>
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
            <p class="heading">{{ $letter->text('sender_sign') }}<br>{{ $letter->text('sign_company') }}</p>
            @include('rochi.print.signature', ['key' => 'delivery'])
        </div>
    </div>
@endsection
