<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Halaman ini belum dibuka untuk Anda</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    @vite('resources/css/portal.css')
</head>
<body>
    <main class="wrap page">
        <h1 class="ruled">Halaman ini belum dibuka untuk Anda</h1>
        <p>{{ $exception->getMessage() ?: 'Akun Anda tidak punya izin untuk halaman ini.' }}</p>
        <p class="actions"><a class="button" href="{{ url('/company') }}">Kembali ke menu portal</a></p>
    </main>
</body>
</html>
