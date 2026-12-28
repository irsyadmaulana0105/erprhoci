@extends('rochi.print.kertas')
@use('App\Enums\Rochi\MemberType')
@php
    $date = static fn ($value) => $value->locale('id')->translatedFormat('j F Y');
    $isIntern = $certificate->member_type === MemberType::Intern;
@endphp
@section('title', 'Surat keterangan kerja ' . str_replace('/', '-', $certificate->number))
@section('content')
    <div class="certificate-title">
        <h1>SURAT KETERANGAN {{ $isIntern ? 'MAGANG' : 'KERJA' }}</h1>
        <p>Nomor: {{ $certificate->number }}</p>
    </div>
    <p>Yang bertanda tangan di bawah ini:</p>
    <dl class="facts">
        <dt>Nama</dt><dd>{{ $certificate->signer_name }}</dd>
        <dt>Jabatan</dt><dd>{{ $certificate->signer_title }}</dd>
        <dt>Perusahaan</dt><dd>{{ $company->name }}</dd>
    </dl>
    <p>menerangkan bahwa:</p>
    <dl class="facts">
        <dt>Nama</dt><dd>{{ $certificate->name }}</dd>
        @if ($certificate->employee_number)
            <dt>Nomor {{ $isIntern ? 'peserta' : 'karyawan' }}</dt><dd>{{ $certificate->employee_number }}</dd>
        @endif
        <dt>Jabatan</dt><dd>{{ $certificate->job_title }}</dd>
    </dl>
    <p class="justify">adalah benar {{ $isIntern ? 'peserta magang' : 'karyawan' }} di {{ $company->name }} sejak {{ $date($certificate->start_date) }} sampai surat ini diterbitkan.</p>
    <p class="justify">Surat keterangan ini dibuat {{ $certificate->purpose ? "untuk keperluan {$certificate->purpose}" : 'untuk dipergunakan sebagaimana mestinya' }}.</p>
    <div class="signatures single">
        <div>
            <p>{{ $city ? "{$city}, " : '' }}{{ $date($certificate->date) }}</p>
            <p class="signature"><strong>{{ $certificate->signer_name }}</strong>{{ $certificate->signer_title }}</p>
        </div>
    </div>
@endsection
