@extends('rochi.print.layout')

@section('title', 'PO')

@php
    $isCancelled = $letter->record->status === \App\Enums\Rochi\PurchaseOrderStatus::Cancelled;
    $order = ['quote_reference', 'project', 'expected_date', 'payment_terms', 'delivery_address'];
    $contact = ['attention', 'phone', 'email'];
@endphp

@section('content')
    <div class="title">
        <h1>{{ $letter->text('title') }}{{ $isCancelled ? ' DIBATALKAN' : '' }}</h1>
        <dl>
            <dt>{{ $letter->text('tag_number') }}</dt><dd>{{ $letter->mark('number') }}</dd>
            <dt>{{ $letter->text('tag_date') }}</dt><dd>{{ $letter->mark('date') }}</dd>
        </dl>
    </div>
    @include('rochi.print.blocks', ['contact' => $contact, 'reference' => $order])
    <p class="justify">{{ $letter->text('opening') }}</p>

    @include('rochi.print.items')

    @if ($letter->shows('notes'))
        <div class="notes"><h2>{{ $letter->text('tag_notes') }}</h2><p>{{ $letter->mark('notes') }}</p></div>
    @endif
    @include('rochi.print.terms', ['count' => 4])
    <div class="signatures">
        <div>
            <p class="heading">{{ $letter->text('vendor_sign') }}</p>
            <p class="signature"><strong>{{ $letter->value('attention') }}</strong>{{ $letter->text('vendor_sign_foot') }}</p>
        </div>
        <div>
            <p class="heading">{{ $letter->text('maker_sign') }}<br>{{ $letter->text('sign_company') }}</p>
            @include('rochi.print.signature', ['key' => 'po_maker'])
        </div>
        <div>
            <p class="heading">{{ $letter->text('approver_sign') }}<br>{{ $letter->text('sign_company') }}</p>
            @include('rochi.print.signature', ['key' => 'po_approver'])
        </div>
    </div>
@endsection
