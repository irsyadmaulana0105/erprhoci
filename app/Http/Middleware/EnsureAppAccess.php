<?php

namespace App\Http\Middleware;

use App\Enums\Rochi\PortalApp;
use App\Services\Rochi\AppAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apps = AppAccess::appsForRoute($request->route());

        abort_unless(
            $apps === [] || AppAccess::allows(...$apps),
            403,
            'Akun Anda belum diberi akses ke ' . implode(' atau ', array_map(static fn (PortalApp $app) => $app->getLabel(), $apps)) . '. Minta superadmin membukanya di menu Data karyawan.',
        );

        abort_if(AppAccess::isForSuperadmin($request->route()) && ! AppAccess::isSuperadmin(), 403, 'Halaman ini hanya untuk superadmin.');

        return $next($request);
    }
}
