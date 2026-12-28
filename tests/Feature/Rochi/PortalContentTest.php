<?php

use App\Models\Common\Offering;
use App\Models\Setting\CompanyProfile;
use App\Scopes\CurrentCompanyScope;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

function portalProfile(int $companyId): CompanyProfile
{
    return CompanyProfile::query()->withoutGlobalScope(CurrentCompanyScope::class)->where('company_id', $companyId)->sole();
}

it('fills empty fields only and can run twice', function () {
    portalProfile($this->testCompany->id)->update(['tagline' => 'Tulisan pemilik', 'about' => null]);
    $count = Offering::query()->count();

    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();

    $profile = portalProfile($this->testCompany->id);

    expect($profile->tagline)->toBe('Tulisan pemilik')
        ->and($profile->about)->toContain('PT. Omega Engineering Indonesia')
        ->and($profile->is_public)->toBeFalsy()
        ->and($profile->hasWideLogo())->toBeTrue()
        ->and(Offering::query()->count())->toBe($count);

    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();
    expect(portalProfile($this->testCompany->id)->only(['tagline', 'about', 'logo']))->toBe($profile->only(['tagline', 'about', 'logo']));
});

it('shows the imported profile on the public page', function () {
    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();
    portalProfile($this->testCompany->id)->update(['is_public' => true]);

    auth()->logout();
    session()->flush();

    $this->get('/')->assertOk()
        ->assertDontSee('Lini produk')
        ->assertSee('QMS-PQS-0002-2025')->assertSee('Gedung PIDI 4.0')->assertSee('Sampoerna');
});

it('copies only the first line of a description into documents', function () {
    $offering = new Offering(['description' => "Kalimat pertama.\n\nSpesifikasi panjang"]);

    expect($offering->summary())->toBe('Kalimat pertama.')
        ->and((new Offering(['description' => str_repeat('a', 400)]))->summary())->toHaveLength(253)
        ->and((new Offering)->summary())->toBeNull();
});
