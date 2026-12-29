<?php

use App\Enums\Rochi\PortalApp;

it('names only the apps this person can open', function () {
    $names = function (): string {
        $page = $this->get("/company/{$this->testCompany->id}/portal")->assertOk()->getContent();

        return str($page)->after('const names = ')->before("\n")->toString();
    };

    expect($names())->toContain('dokumen', 'karyawan', 'proyek', 'opex-capex', 'pengguna');

    session()->flush();
    $this->actingAs(memberWith(['absensi']));
    expect($names())->toContain('karyawan', 'menu portal')->not->toContain('dokumen')->not->toContain('opex-capex');
});

it('recognises every app by the third part of its address', function (PortalApp $app) {
    $path = parse_url($app->getUrl($this->testCompany), PHP_URL_PATH);

    expect(explode('/', $path)[3])->toBe($app->path());
})->with(PortalApp::cases());

it('leaves the loading screen out for visitors', function () {
    auth()->logout();

    $this->get('/portal')->assertDontSee('id="loading-screen"', false);
    $this->get('/company/login')->assertDontSee('id="loading-screen"', false);
});
