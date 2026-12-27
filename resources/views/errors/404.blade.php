<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Halaman tidak ditemukan</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    @vite('resources/css/portal.css')
</head>
<body>
    <main class="wrap page">
        <h1 class="ruled">Halaman tidak ditemukan</h1>
        <p>Alamatnya mungkin salah ketik, atau isinya sudah dihapus.</p>
        <p class="actions"><a class="button" href="{{ url('/') }}">Kembali ke halaman depan</a></p>
    </main>
</body>
</html>
