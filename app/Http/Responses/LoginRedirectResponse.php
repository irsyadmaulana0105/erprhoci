<?php

namespace App\Http\Responses;

use App\Filament\Company\Pages\Rochi\Overview;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\LoginResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LoginRedirectResponse extends LoginResponse
{
    public function toResponse($request): RedirectResponse | Redirector
    {
        $company = Filament::getUserDefaultTenant(Filament::auth()->user());

        // Panel::getUrl() membuka menu pertama, dan di sini itu menu Dokumen.
        $url = $company
            ? Overview::getUrl(panel: 'company', tenant: $company)
            : Filament::getPanel('company')->getUrl();

        return redirect()->intended($url);
    }
}
