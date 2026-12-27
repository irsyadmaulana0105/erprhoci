@extends('rochi.print.layout')

@section('title', 'PO')

@php
    $brand = $letter->company->name;
    $isCancelled = $letter->record->status === \App\Enums\Rochi\PurchaseOrderStatus::Cancelled;
    $maker = $letter->signatory('po_maker');
    $approver = $letter->signatory('po_approver');
    $order = ['quote_reference' => 'Ref. Penawaran', 'project' => 'Proyek / Divisi', 'expected_date' => 'Batas Pengiriman', 'payment_terms' => 'Syarat Pembayaran', 'delivery_address' => 'Alamat Pengiriman'];
    $contact = ['attention' => 'UP / PIC', 'phone' => 'Telp / WA', 'email' => 'Email'];
@endphp

@section('content')
    <div class="title">
        <h1>PURCHASE ORDER (PO){{ $isCancelled ? ' DIBATALKAN' : '' }}</h1>
        <dl>
            <dt>No. PO:</dt><dd>{{ $letter->mark('number') }}</dd>
            <dt>Tanggal PO:</dt><dd>{{ $letter->mark('date') }}</dd>
        </dl>
    </div>
    <div class="blocks">
        <section>
            <h2>KEPADA VENDOR / SUPPLIER</h2>
            <p><strong>{{ $letter->mark('party') }}</strong></p>
            @if ($letter->value('address'))<p>{{ $letter->mark('address') }}</p>@endif
            @foreach ($contact as $key => $label)
                @if ($letter->value($key))<p><b>{{ $label }}:</b> {{ $letter->mark($key) }}</p>@endif
            @endforeach
        </section>
        @if (collect(array_keys($order))->contains(fn ($key) => $letter->value($key)))
            <section>
                <h2>INFORMASI ORDER & PENGIRIMAN</h2>
                @foreach ($order as $key => $label)
                    @if ($letter->value($key))<p><b>{{ $label }}:</b> {{ $letter->mark($key) }}</p>@endif
                @endforeach
            </section>
        @endif
    </div>
    <p class="justify">{{ $letter->value('quote_reference') ? 'Berdasarkan surat penawaran harga dari pihak Bapak/Ibu, bersama' : 'Bersama' }} ini kami menerbitkan Purchase Order (PO) untuk pengadaan barang/jasa dengan rincian sebagai berikut:</p>

    @include('rochi.print.items')

    @if ($letter->value('notes'))
        <div class="notes"><h2>Catatan:</h2><p>{{ $letter->mark('notes') }}</p></div>
    @endif
    <div class="notes">
        <h2>Syarat & Ketentuan Order (Terms & Conditions):</h2>
        <ul>
            <li><b>Nomor Referensi PO:</b> Harap mencantumkan Nomor PO di atas pada Surat Jalan (Delivery Order), Invoice, dan Faktur Pajak.</li>
            <li><b>Kualitas & Garansi:</b> Barang/jasa harus sesuai spesifikasi teknis, baru (100% original), dan bergaransi sesuai kesepakatan.</li>
            <li><b>Keterlambatan & Penolakan:</b> {{ $brand }} berhak menolak barang yang rusak/tidak sesuai spesifikasi atau mengenakan penalti keterlambatan sesuai kesepakatan.</li>
            <li><b>Dokumen Penagihan:</b> Pembayaran diproses setelah kami menerima dokumen lengkap (Invoice asli, Surat Jalan bertanda tangan penerima, Copy PO, dan Faktur Pajak).</li>
        </ul>
    </div>
    <div class="signatures">
        <div>
            <p><b>KONFIRMASI VENDOR,</b><br>Diterima & Disetujui oleh,</p>
            <p class="signature"><strong>{{ $letter->value('attention') }}</strong>Nama, Jabatan & Stempel</p>
        </div>
        <div>
            <p><b>DIBUAT OLEH,</b><br>{{ mb_strtoupper($brand) }}</p>
            <p class="signature"><strong>@if ($maker['name']){{ $letter->mark('po_maker', $maker['name']) }}@endif</strong>{{ $maker['title'] }}</p>
        </div>
        <div>
            <p><b>DISETUJUI OLEH,</b><br>{{ mb_strtoupper($brand) }}</p>
            <p class="signature"><strong>@if ($approver['name']){{ $letter->mark('po_approver', $approver['name']) }}@endif</strong>{{ $approver['title'] }}</p>
        </div>
    </div>
@endsection
