<?php

use App\Models\Common\Offering;
use App\Models\Company;
use App\Scopes\CurrentCompanyScope;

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
    $this->get('/katalog')->assertNotFound();
});

it('shows only published offerings of the portal company to guests', function () {
    publishPortal($this->testCompany);
    $published = Offering::factory()->for($this->testCompany)->create(['name' => 'Kabel tampil', 'is_published' => true, 'price' => 1_500_000]);
    $hidden = Offering::factory()->for($this->testCompany)->create(['name' => 'Kabel rahasia']);

    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    $foreign = Offering::factory()->for($other)->create(['name' => 'Kabel perusahaan lain', 'is_published' => true]);

    visitAsGuest();

    $this->get('/')->assertOk()->assertSee('Pembuka uji')->assertSee('Kabel tampil')->assertSee('Foto belum diunggah');
    $this->get('/katalog')->assertOk()->assertSee('Kabel tampil')->assertDontSee('Kabel rahasia')->assertDontSee('Kabel perusahaan lain');
    $this->get("/katalog/{$published->id}")->assertOk();
    $this->get("/katalog/{$hidden->id}")->assertNotFound();
    $this->get("/katalog/{$foreign->id}")->assertNotFound();
});

it('filters the catalog and explains an empty result', function () {
    publishPortal($this->testCompany);
    Offering::factory()->for($this->testCompany)->create(['name' => 'Panel listrik', 'description' => null, 'category' => 'Listrik', 'is_published' => true]);
    Offering::factory()->for($this->testCompany)->create(['name' => 'Pipa air', 'description' => null, 'category' => 'Pipa', 'is_published' => true]);

    $this->get('/katalog?cari=panel')->assertSee('Panel listrik')->assertDontSee('Pipa air');
    $this->get('/katalog?kategori=Pipa')->assertSee('Pipa air')->assertDontSee('Panel listrik');
    $this->get('/katalog?cari=%25')->assertSee('Tidak ada yang cocok');
});

it('hides the price when asked and escapes user content', function () {
    publishPortal($this->testCompany, ['about' => '<script>alert(1)</script>']);
    $offering = Offering::factory()->for($this->testCompany)->create(['is_published' => true, 'show_price' => false, 'price' => 123_456_00]);

    $this->get("/katalog/{$offering->id}")->assertSee('Harga sesuai permintaan')->assertDontSee('123,456');
    $this->get('/')->assertDontSee('<script>alert(1)</script>', false);
});

it('stores prices above the old integer limit', function () {
    $offering = Offering::factory()->for($this->testCompany)->create(['price' => 75_000_000_00]);

    expect($offering->fresh()->price)->toBe(75_000_000_00);
});

it('links photos without a host, so they load from any address of the server', function () {
    expect(Illuminate\Support\Facades\Storage::disk('public')->url('catalog/a.jpg'))->toBe('/storage/catalog/a.jpg');
});
