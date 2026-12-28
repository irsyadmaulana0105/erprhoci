<?php

namespace App\Http\Middleware;

use App\Filament\Company\Pages\Rochi\NewPassword;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kata sandi sementara hanya bisa dipakai untuk membuat kata sandi sendiri.
 */
class EnsureOwnPassword
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->must_change_password || $request->routeIs(NewPassword::getRouteName('company'))) {
            return $next($request);
        }

        abort_unless($user->currentCompany, 403, 'Akun Anda sudah tidak terhubung ke portal. Hubungi superadmin.');

        return redirect()->guest(NewPassword::getUrl(panel: 'company', tenant: $user->currentCompany));
    }
}
