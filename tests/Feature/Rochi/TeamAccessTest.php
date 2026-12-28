<?php

use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Pages\Auth\Login;
use App\Models\Company;
use App\Models\Rochi\PurchaseOrder;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;

use function Pest\Livewire\livewire;

function addMember(string $role = 'editor'): User
{
    livewire(Users::class)
        ->callAction('createUser', ['name' => 'Rina Uji', 'email' => 'rina@example.com', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123', 'role' => $role, 'apps' => ['dokumen', 'proyek']])
        ->assertHasNoActionErrors();

    return User::where('email', 'rina@example.com')->sole();
}

it('has no public registration, password reset, or social login', function () {
    auth()->logout();

    $panel = Filament::getPanel('company');
    expect($panel->hasRegistration())->toBeFalse()->and($panel->hasPasswordReset())->toBeFalse();
    $this->get('/company/login')->assertOk()->assertDontSee('GitHub');
    $this->get('/company/register')->assertRedirect('/company/login');
});

it('lets the owner create an account that can log in', function () {
    $user = addMember();

    expect($user->belongsToCompany($this->testCompany))->toBeTrue()
        ->and($user->current_company_id)->toBe($this->testCompany->id)
        ->and($user->ownedCompanies()->count())->toBe(0);

    auth()->logout();
    Filament::setCurrentPanel(Filament::getPanel('company'));
    livewire(Login::class)->fillForm(['email' => 'rina@example.com', 'password' => 'salah-sekali'])->call('authenticate')->assertHasFormErrors();
    livewire(Login::class)->fillForm(['email' => 'rina@example.com', 'password' => 'rahasia-123'])->call('authenticate')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});

it('keeps user management and deletion away from editors', function () {
    $user = addMember('editor');
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);

    expect($this->testUser->can('delete', $order))->toBeTrue()
        ->and($user->can('update', $order))->toBeTrue()
        ->and($user->can('delete', $order))->toBeFalse();

    $this->actingAs($user);
    expect(Users::canAccess())->toBeFalse();
    livewire(Users::class)->assertForbidden();
});

it('changes a password and revokes access', function () {
    $user = addMember();

    livewire(Users::class)
        ->callTableAction('changePassword', $user, ['password' => 'sandi-baru-9', 'password_confirmation' => 'sandi-baru-9'])
        ->assertHasNoTableActionErrors()
        ->callTableAction('remove', $user);

    $user = User::find($user->id);
    expect(Hash::check('sandi-baru-9', $user->password))->toBeTrue()
        ->and($user->belongsToCompany($this->testCompany->fresh()))->toBeFalse()
        ->and($user->can('create', Company::class))->toBeFalse();
});

it('installs the first company once', function () {
    $this->artisan('rochi:install')->assertFailed();

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    User::query()->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    auth()->logout();
    session()->flush();

    $this->artisan('rochi:install', ['--company' => 'Rochi', '--name' => 'Admin Rochi', '--email' => 'admin@example.com'])
        ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'rahasia-123')
        ->assertSuccessful();

    $user = User::where('email', 'admin@example.com')->sole();
    expect($user->currentCompany->name)->toBe('Rochi')
        ->and($user->currentCompany->locale->language)->toBe('id')
        ->and($user->currentCompany->locale->timezone)->toBe('Asia/Jakarta')
        ->and($user->currentCompany->profile->is_public)->toBeFalse();
});
