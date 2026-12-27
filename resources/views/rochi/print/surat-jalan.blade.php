@extends('rochi.print.layout')

@section('title', 'Surat jalan')

@php
    $brand = $letter->company->name;
    $sender = $letter->signatory('delivery');
    $contact = ['recipient' => 'UP / Penerima', 'phone' => 'Telp / WA', 'department' => 'Departemen / Area'];
    $reference = ['client_po_number' => 'No. PO Client', 'project' => 'No. Kontrak / Proyek', 'quotation' => 'No. Penawaran', 'shipping_method' => 'Metode Pengiriman', 'driver' => 'Nama Pengemudi / Ekspedisi', 'vehicle' => 'No. Polisi'];
@endphp

@section('content')
    <div class="title">
        <h1>SURAT JALAN (DELIVERY ORDER)</h1>
        <dl>
            <dt>No. Surat Jalan:</dt><dd>{{ $letter->mark('number') }}</dd>
            <dt>Tanggal Kirim:</dt><dd>{{ $letter->mark('date') }}</dd>
        </dl>
    </div>
    <div class="blocks">
        <section>
            <h2>KEPADA / TUJUAN PENGIRIMAN (CLIENT)</h2>
            <p><strong>{{ $letter->mark('party') }}</strong></p>
            <p>{{ $letter->mark('address') }}</p>
            @foreach ($contact as $key => $label)
                @if ($letter->value($key))<p><b>{{ $label }}:</b> {{ $letter->mark($key) }}</p>@endif
            @endforeach
        </section>
        @if (collect(array_keys($reference))->contains(fn ($key) => $letter->value($key)))
            <section>
                <h2>INFORMASI REFERENSI & EKSPEDISI</h2>
                @foreach ($reference as $key => $label)
                    @if ($letter->value($key))<p><b>{{ $label }}:</b> {{ $letter->mark($key) }}</p>@endif
                @endforeach
            </section>
        @endif
    </div>
    <p class="justify">Harap diterima dengan baik barang / perlengkapan yang dikirimkan oleh {{ $brand }} dengan rincian sebagai berikut:</p>

    @include('rochi.print.items')

    @if ($letter->value('notes'))
        <div class="notes"><h2>Catatan:</h2><p>{{ $letter->mark('notes') }}</p></div>
    @endif
    <div class="notes">
        <h2>Catatan Pemeriksaan & Serah Terima Barang:</h2>
        <ul>
            <li><b>Pemeriksaan Fisik:</b> Barang di atas telah diperiksa jumlah dan kondisi fisiknya pada saat serah terima di lokasi tujuan.</li>
            <li><b>Klaim & Ketidaksesuaian:</b> Apabila terdapat kekurangan jumlah atau kerusakan fisik, harap segera dicatat pada kolom keterangan di atas dan dilaporkan maksimal 1×24 jam setelah barang diterima.</li>
            <li><b>Distribusi Lembar Surat Jalan:</b> Lembar 1 (Putih): Client | Lembar 2 (Merah/Copy): Arsip {{ $brand }} (wajib dikembalikan bertanda tangan & berstempel).</li>
        </ul>
    </div>
    <div class="signatures">
        <div>
            <p><b>DITERIMA OLEH,</b><br>{{ $letter->value('party') }}</p>
            <p class="signature"><strong>{{ $letter->record->received_by }}</strong>Nama, Jabatan & Stempel<br>Tgl. Terima: ____/____/{{ $letter->record->date?->year }}</p>
        </div>
        <div>
            <p><b>PENGIRIM / KURIR / DRIVER,</b><br>{{ $letter->value('shipping_method') ?? 'Ekspedisi / Logistik' }}</p>
            <p class="signature"><strong>{{ $letter->value('driver') }}</strong>Nama & Tanda Tangan</p>
        </div>
        <div>
            <p><b>HORMAT KAMI (PENGIRIM),</b><br>{{ mb_strtoupper($brand) }}</p>
            <p class="signature"><strong>@if ($sender['name']){{ $letter->mark('delivery', $sender['name']) }}@endif</strong>{{ $sender['title'] }}</p>
        </div>
    </div>
@endsection
