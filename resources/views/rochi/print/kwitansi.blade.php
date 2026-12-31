@extends('rochi.print.kertas')
@use('App\Utilities\Currency\CurrencyAccessor')
@use('App\Utilities\Currency\CurrencyConverter')
@section('title', 'Kwitansi ' . $entry->receiptNumber())
@section('content')
    <div class="certificate-title">
        <h1>KWITANSI</h1>
        <p>Nomor: {{ $entry->receiptNumber() }}</p>
    </div>
    <dl class="facts">
        <dt>Sudah terima dari</dt><dd>{{ $company->name }}</dd>
        <dt>Uang sejumlah</dt><dd>{{ $words }}</dd>
        <dt>Untuk pembayaran</dt><dd>Reimburse {{ $entry->description }}</dd>
        @if ($entry->bank_account)
            <dt>Rekening tujuan</dt><dd>{{ $entry->bank_account }}</dd>
        @endif
    </dl>
    <p class="receipt-amount">{{ CurrencyConverter::formatCentsToMoney($entry->amount, CurrencyAccessor::getDefaultCurrency()) }}</p>
    <div class="signatures single">
        <div>
            <p>{{ $city ? "{$city}, " : '' }}{{ $entry->date->locale('id')->translatedFormat('j F Y') }}<br>Penerima</p>
            <p class="signature"><strong>{{ $recipient }}</strong></p>
        </div>
    </div>
@endsection
