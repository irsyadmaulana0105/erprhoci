<?php

namespace App\Http\Controllers\Rochi;

use App\Http\Controllers\Controller;
use App\Models\Setting\CompanyProfile;
use App\Scopes\CurrentCompanyScope;
use App\Support\PhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicPortalController extends Controller
{
    public function home(Request $request): View | RedirectResponse
    {
        $profile = $request->boolean('pratinjau') ? $this->draft($request) : $this->profile();

        if (! $profile) {
            return redirect(Filament::getDefaultPanel()->getUrl());
        }

        app()->setLocale('id');

        return view('rochi.public.home', [
            'profile' => $profile,
            'company' => $profile->company,
            'whatsapp' => PhoneNumber::normalize($profile->whatsapp),
            'address' => $profile->address()->withoutGlobalScope(CurrentCompanyScope::class)->first(),
        ]);
    }

    private function profile(): ?CompanyProfile
    {
        return $this->profiles()
            ->where('is_public', true)
            ->when(config('portal.company_id'), static fn (Builder $query, $id) => $query->where('company_id', $id))
            ->orderBy('company_id')
            ->first();
    }

    /**
     * Isi yang belum ditampilkan hanya bisa dilihat pemilik perusahaan.
     */
    private function draft(Request $request): ?CompanyProfile
    {
        $user = $request->user();
        $company = $user?->currentCompany;

        return $company && $user->ownsCompany($company)
            ? $this->profiles()->where('company_id', $company->id)->first()
            : $this->profile();
    }

    private function profiles(): Builder
    {
        return CompanyProfile::query()->withoutGlobalScope(CurrentCompanyScope::class)->with('company');
    }
}
