<?php

use App\Filament\Company\Pages\Rochi\CompanyProfilePage;
use App\Models\Common\Offering;
use App\Models\Company;
use App\Models\Setting\CompanyProfile;
use App\Scopes\CurrentCompanyScope;

use function Pest\Livewire\livewire;

function publishPortal(Company $company, array $attributes = []): void
{
    $company->profile()->withoutGlobalScope(CurrentCompanyScope::class)->first()
        ->update(['is_public' => true, 'tagline' => 'Pembuka uji', ...$attributes]);
}

function visitAsGuest(): void
{
    auth()->logout();
    session()->flush();
}

it('sends visitors to the panel while the public page is off', function () {
    visitAsGuest();

    $this->get('/')->assertRedirect();
    $this->get('/?pratinjau=1')->assertRedirect();
});

it('shows the company profile to guests without the catalog', function () {
    publishPortal($this->testCompany, ['email' => 'halo@example.com', 'services' => 'Panel: rakit panel', 'about' => '<script>alert(1)</script>']);
    Offering::factory()->for($this->testCompany)->create(['name' => 'Kabel rahasia', 'is_published' => true]);

    visitAsGuest();

    $this->get('/')->assertOk()
        ->assertSee('Pembuka uji')->assertSee('rakit panel')->assertSee('Foto belum diunggah')
        ->assertSee('mailto:halo@example.com?subject=Permintaan%20katalog', false)
        ->assertDontSee('Kabel rahasia')->assertDontSee('Pratinjau')
        ->assertDontSee('<script>alert(1)</script>', false);
    $this->get('/katalog')->assertNotFound();
});

it('lets only the owner preview a profile that is not public yet', function () {
    publishPortal($this->testCompany, ['is_public' => false]);

    $this->get('/?pratinjau=1')->assertOk()->assertSee('Pembuka uji')->assertSee('belum bisa dilihat pengunjung');
    $this->get('/')->assertRedirect();

    $this->actingAs(memberWith(['dokumen']));
    $this->get('/?pratinjau=1')->assertRedirect();
});

it('edits the public profile from the portal and keeps the letterhead', function () {
    publishPortal($this->testCompany, ['is_public' => false, 'letter' => ['legal_name' => 'PT Uji']]);

    livewire(CompanyProfilePage::class)
        ->assertSee('Belum tampil')
        ->fillForm(['is_public' => true, 'tagline' => 'Kalimat baru', 'services' => 'Kalibrasi: flow meter'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSee('Sudah tampil');

    expect(CompanyProfile::query()->where('company_id', $this->testCompany->id)->sole()->letter['legal_name'])->toBe('PT Uji');

    visitAsGuest();
    $this->get('/')->assertOk()->assertSee('Kalimat baru')->assertSee('flow meter');
});

it('stores prices above the old integer limit', function () {
    $offering = Offering::factory()->for($this->testCompany)->create(['price' => 75_000_000_00]);

    expect($offering->fresh()->price)->toBe(75_000_000_00);
});

it('links photos without a host, so they load from any address of the server', function () {
    expect(Illuminate\Support\Facades\Storage::disk('public')->url('catalog/a.jpg'))->toBe('/storage/catalog/a.jpg');
});
