@php($profile = $company->profile)
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    @vite('resources/css/surat.css')
</head>
<body class="checked">
    <div class="toolbar">
        <div class="tools"><button type="button" class="primary" onclick="window.print()">Cetak atau simpan PDF</button></div>
        <p>Di jendela cetak, pilih Simpan sebagai PDF kalau tidak ingin mencetak.</p>
    </div>
    <div class="workspace single-paper">
        <main class="paper">
            <header class="letterhead">
                @if ($profile?->logo)
                    <img src="{{ $profile->logo_url }}" alt="{{ $company->name }}">
                @endif
                <div>
                    <strong class="company">{{ mb_strtoupper($company->name) }}</strong>
                    @if ($profile?->letter['legal_name'] ?? null)<strong>{{ mb_strtoupper($profile->letter['legal_name']) }}</strong>@endif
                    @foreach ($profile?->letterOffices() ?? [] as $office)
                        <span><b>{{ $office['title'] }}{{ $office['text'] ? ':' : '' }}</b> {{ $office['text'] }}</span>
                    @endforeach
                    @if ($profile?->whatsapp || $profile?->phone_number)<span><b>WhatsApp:</b> {{ implode(' / ', array_filter([$profile->whatsapp, $profile->phone_number])) }}</span>@endif
                    @if ($profile?->email)<span><b>Email:</b> {{ $profile->email }}</span>@endif
                </div>
            </header>
            <div class="body certificate">@yield('content')</div>
        </main>
    </div>
</body>
</html>
