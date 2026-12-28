@php($image = $letter->signatureImage($key))
<p @class(['signature', 'signed' => $image])>
    @if ($image)<img src="{{ $image }}" alt="Tanda tangan {{ $letter->signatory($key)['name'] }}">@endif
    <strong>{{ $letter->signatoryText($key, 'name') }}</strong>{{ $letter->signatoryText($key, 'title') }}
</p>
