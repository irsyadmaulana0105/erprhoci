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
    Offering::factory()->for($this->testCompany)->create(['name' => 'SCARA Robot', 'price' => 5_000_00]);

    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();

    $profile = portalProfile($this->testCompany->id);
    $count = Offering::query()->count();

    expect($profile->tagline)->toBe('Tulisan pemilik')
        ->and($profile->about)->toContain('PT. Omega Engineering Indonesia')
        ->and($profile->is_public)->toBeFalsy()
        ->and($profile->hasWideLogo())->toBeTrue()
        ->and(Offering::query()->where('name', 'SCARA Robot')->sole()->price)->toBe(5_000_00);

    Offering::query()->whereNotNull('image')->pluck('image')->each(fn (string $path) => Storage::disk('public')->assertExists($path));

    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();
    expect(Offering::query()->count())->toBe($count);
});

it('shows the profile and product lines on the public page', function () {
    $this->artisan('rochi:content', ['--company' => $this->testCompany->id])->assertSuccessful();
    portalProfile($this->testCompany->id)->update(['is_public' => true]);

    auth()->logout();
    session()->flush();

    $this->get('/')->assertOk()
        ->assertSee('Lini produk')->assertSee('AGV dan AMR')->assertSee('4 pilihan')
        ->assertSee('QMS-PQS-0002-2025')->assertSee('Gedung PIDI 4.0')->assertSee('Sampoerna');
    $this->get('/katalog?kategori=Conveyor')->assertOk()->assertSee('Belt Conveyor')->assertDontSee('SCARA Robot');
});

it('copies only the first line of a description into documents', function () {
    $offering = new Offering(['description' => "Kalimat pertama.\n\nSpesifikasi panjang"]);

    expect($offering->summary())->toBe('Kalimat pertama.')
        ->and((new Offering(['description' => str_repeat('a', 400)]))->summary())->toHaveLength(253)
        ->and((new Offering)->summary())->toBeNull();
});
