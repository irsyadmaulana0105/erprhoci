<?php

namespace App\Http\Controllers\Rochi;

use App\Http\Controllers\Controller;
use App\Models\Common\Offering;
use App\Models\Company;
use App\Models\Setting\CompanyProfile;
use App\Scopes\CurrentCompanyScope;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PublicPortalController extends Controller
{
    public function home(): View | RedirectResponse
    {
        $profile = $this->profile();

        if (! $profile) {
            return redirect(Filament::getDefaultPanel()->getUrl());
        }

        return $this->page('rochi.public.home', $profile, [
            'offerings' => $this->offerings($profile)->latest('id')->limit(6)->get(),
            'lines' => $this->lines($profile),
        ]);
    }

    public function catalog(Request $request): View
    {
        $profile = $this->profileOrFail();
        $search = trim($request->string('cari')->limit(100, '')->toString());
        $category = $request->string('kategori')->limit(100, '')->toString();

        $offerings = $this->offerings($profile)
            ->when($search !== '', static fn (Builder $query) => $query->where(static function (Builder $query) use ($search) {
                $term = '%' . addcslashes($search, '%_\\') . '%';

                $query->where('name', 'like', $term)->orWhere('description', 'like', $term);
            }))
            ->when($category !== '', static fn (Builder $query) => $query->where('category', $category))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return $this->page('rochi.public.catalog', $profile, [
            'offerings' => $offerings,
            'categories' => $this->categories($profile),
            'search' => $search,
            'category' => $category,
        ]);
    }

    public function show(int $offering): View
    {
        $profile = $this->profileOrFail();

        return $this->page('rochi.public.offering', $profile, [
            'offering' => $this->offerings($profile)->findOrFail($offering),
        ]);
    }

    private function page(string $view, CompanyProfile $profile, array $data): View
    {
        app()->setLocale('id');

        return view($view, [
            ...$data,
            'profile' => $profile,
            'company' => $profile->company,
            'address' => $profile->address()->withoutGlobalScope(CurrentCompanyScope::class)->first(),
            'currency' => $this->currency($profile->company),
        ]);
    }

    private function profile(): ?CompanyProfile
    {
        return CompanyProfile::query()
            ->withoutGlobalScope(CurrentCompanyScope::class)
            ->with('company')
            ->where('is_public', true)
            ->when(config('portal.company_id'), static fn (Builder $query, $id) => $query->where('company_id', $id))
            ->orderBy('company_id')
            ->first();
    }

    private function profileOrFail(): CompanyProfile
    {
        return $this->profile() ?? abort(404);
    }

    private function offerings(CompanyProfile $profile): Builder
    {
        return Offering::query()
            ->withoutGlobalScope(CurrentCompanyScope::class)
            ->where('company_id', $profile->company_id)
            ->where('is_published', true);
    }

    /**
     * Satu barang mewakili tiap kategori, yaitu yang pertama dimasukkan.
     */
    private function lines(CompanyProfile $profile): Collection
    {
        $counts = $this->offerings($profile)
            ->whereNotNull('category')
            ->groupBy('category')
            ->selectRaw('min(id) as first_id, count(*) as total')
            ->pluck('total', 'first_id');

        return $this->offerings($profile)
            ->whereKey($counts->keys())
            ->orderBy('id')
            ->get()
            ->each(static fn (Offering $offering) => $offering->setAttribute('total', $counts[$offering->id]));
    }

    private function categories(CompanyProfile $profile): array
    {
        return $this->offerings($profile)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }

    private function currency(Company $company): string
    {
        return $company->currencies()
            ->withoutGlobalScope(CurrentCompanyScope::class)
            ->where('enabled', true)
            ->value('code') ?? 'IDR';
    }
}
