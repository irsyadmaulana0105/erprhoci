@extends('rochi.public.layout')

@section('title', 'Katalog ' . $company->name)

@section('content')
    <div class="wrap page">
        <h1 class="ruled">Katalog</h1>

        <form class="filter" method="get" action="{{ route('portal.catalog') }}" role="search">
            <div>
                <label for="cari">Cari barang atau jasa</label>
                <input id="cari" name="cari" type="search" value="{{ $search }}" maxlength="100">
            </div>
            @if ($categories)
                <div>
                    <label for="kategori">Kategori</label>
                    <select id="kategori" name="kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $option)
                            <option value="{{ $option }}" @selected($option === $category)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button class="button" type="submit">Cari</button>
        </form>

        @if ($offerings->isNotEmpty())
            @include('rochi.public.offering-list')

            @if ($offerings->hasPages())
                <nav class="pages" aria-label="Halaman katalog">
                    @if ($offerings->previousPageUrl())
                        <a href="{{ $offerings->previousPageUrl() }}" rel="prev">Sebelumnya</a>
                    @endif
                    <span>Halaman {{ $offerings->currentPage() }} dari {{ $offerings->lastPage() }}</span>
                    @if ($offerings->nextPageUrl())
                        <a href="{{ $offerings->nextPageUrl() }}" rel="next">Berikutnya</a>
                    @endif
                </nav>
            @endif
        @elseif ($search !== '' || $category !== '')
            <p>Tidak ada yang cocok dengan pencarian ini. <a href="{{ route('portal.catalog') }}">Tampilkan semua isi katalog</a>.</p>
        @else
            <p>Katalog sedang disiapkan. Tanyakan barang atau jasa yang Anda cari lewat <a href="#kontak">kontak kami</a>.</p>
        @endif
    </div>
@endsection
