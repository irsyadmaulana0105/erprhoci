<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Halaman cetak dibuka di luar panel, jadi tamu diarahkan ke halaman login panel.
        $middleware->redirectGuestsTo(static fn () => route('filament.company.auth.login'));

        // Tailscale di server meneruskan pengunjung lewat 127.0.0.1. Tanpa ini semua orang terbaca satu alamat dan berbagi batas percobaan login.
        $middleware->trustProxies(at: ['127.0.0.1', '::1'], headers: Request::HEADER_X_FORWARDED_FOR);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
