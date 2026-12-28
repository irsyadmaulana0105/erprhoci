<?php

use App\Models\Company;
use App\Models\Setting\Currency;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\TeamService;
use Filament\Facades\Filament;

uses(Tests\TestCase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function useRupiah(Company $company): void
{
    Currency::query()->where('company_id', $company->id)->update(['enabled' => false]);
    Currency::factory()->forCurrency('IDR')->createQuietly(['company_id' => $company->id, 'enabled' => true]);
    CompanySettingsService::invalidateSettings($company->id);
}

function memberWith(array $apps, string $role = 'editor', string $email = 'anggota@example.com', string $type = 'karyawan'): User
{
    return app(TeamService::class)->addMember(User::query()->oldest('id')->first(), Filament::getTenant()->fresh(), [
        'name' => 'Anggota', 'email' => $email, 'password' => 'rahasia-123', 'role' => $role, 'apps' => $apps, 'member_type' => $type,
    ]);
}
