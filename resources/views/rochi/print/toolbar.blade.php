@php
    $settings = \App\Filament\Company\Clusters\Settings\Pages\CompanyProfile::class;
    $target = $isPreview ? '_blank' : '_self';
@endphp
<div class="toolbar">
    <div class="tools" role="toolbar" aria-label="Ubah surat">
        <button type="button" class="primary" id="save" disabled>Simpan</button>
        <button type="button" id="undo" title="Ctrl+Z" disabled>Urungkan</button>
        <button type="button" id="redo" title="Ctrl+Y" disabled>Ulangi</button>
        <button type="button" id="add-row">Tambah baris</button>
        <button type="button" id="delete-row" disabled>Hapus baris</button>
        @if ($isPreview)<a href="{{ $letter->printUrl(['ubah' => 1]) }}" target="_blank" data-leave>Layar penuh</a>@endif
        <a href="{{ $letter->printUrl() }}" target="{{ $target }}" data-leave>Periksa dan cetak</a>
    </div>
    <p id="status" role="status">Klik tulisan mana pun di surat, lalu ketik.</p>
    <div id="errors" class="alert" role="alert" hidden></div>
    <details class="help">
        <summary>Petunjuk</summary>
        <ul>
            <li>Isian yang dikosongkan tidak ikut dicetak.</li>
            <li>Baris baru masuk di bawah baris yang sedang diklik. Tekan Enter di kolom harga baris terakhir untuk menambah baris.</li>
            <li>Total dan PPN dihitung ulang setelah disimpan.</li>
            @if ($letter->type === 'penawaran')<li>Angka hari di masa berlaku ikut mengubah tanggal berakhirnya.</li>@endif
            @if ($letter->hasLockedNumber())<li>Nomor terkunci karena surat sudah dikirim.</li>@endif
            <li>Kop, judul, nama PT, dan alamat yang diubah di sini hanya berlaku untuk surat ini.
                @if ($letter->company->profile && $settings::canView($letter->company->profile))
                    Untuk semua surat, ubah di <a href="{{ $settings::getUrl(panel: 'company', tenant: $letter->company) }}" target="{{ $target }}" data-leave>pengaturan perusahaan</a>.
                @endif
            </li>
            <li>Pajak, diskon, dan pilihan dari katalog diatur di <a href="{{ $letter->editUrl() }}" target="{{ $isPreview ? '_top' : '_self' }}" data-leave>formulir lengkap</a>.</li>
        </ul>
    </details>
</div>
