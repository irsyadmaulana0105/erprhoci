<?php

use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\NewPassword;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Pages\Auth\Login;
use App\Models\Employeeship;
use App\Models\User;
use App\Services\Rochi\TeamService;
use App\Support\PhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Livewire\livewire;

const NEW_EMPLOYEE = ['name' => 'Rina Uji', 'nik' => '3500000000000001', 'phone' => '0812-0000-0001', 'email' => 'rina@example.com', 'role' => 'editor', 'apps' => ['absensi']];

function guestPanel(): void
{
    auth()->logout();
    session()->flush();
    Filament::setCurrentPanel(Filament::getPanel('company'));
}

it('creates an account from name, NIK, phone, and email with a temporary password to send', function () {
    $page = livewire(Users::class)->callAction('createUser', NEW_EMPLOYEE)->assertHasNoActionErrors();
    $issued = $page->get('issued');
    $user = User::where('email', 'rina@example.com')->sole();

    expect($user->phone)->toBe('6281200000001')
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check($issued['password'], $user->password))->toBeTrue()
        ->and($issued['message'])->toContain($issued['password'], '/absen', 'rina@example.com')->not->toContain('3500000000000001')
        ->and($issued['whatsapp'])->toStartWith('https://wa.me/6281200000001?text=');

    // NIK hanya tersimpan terenkripsi.
    $membership = Employeeship::whereBelongsTo($user)->sole();
    expect($membership->nik)->toBe('3500000000000001')
        ->and(DB::table('company_user')->where('user_id', $user->id)->value('nik'))->not->toContain('3500000000000001')
        ->and($membership->toArray())->not->toHaveKey('nik');

    $page->call('forgetIssued')->assertSet('issued', null);
});

it('rejects a bad NIK and a phone number that is incomplete or taken', function () {
    livewire(Users::class)->callAction('createUser', NEW_EMPLOYEE)->assertHasNoActionErrors();

    livewire(Users::class)
        ->callAction('createUser', [...NEW_EMPLOYEE, 'email' => 'lain@example.com', 'nik' => '123', 'phone' => '+62 812 0000 0001'])
        ->assertHasActionErrors(['nik', 'phone']);
    livewire(Users::class)->callAction('createUser', [...NEW_EMPLOYEE, 'email' => 'lain@example.com', 'phone' => '0812'])->assertHasActionErrors(['phone']);
    expect(User::where('email', 'lain@example.com')->exists())->toBeFalse();
});

it('edits identity without touching the password', function () {
    $user = memberWith(['absensi']);
    $before = $user->password;

    livewire(Users::class)
        ->callTableAction('changeAccess', $user, ['name' => 'Nama Baru', 'phone' => '0812 0000 0009', 'nik' => '3500000000000009', 'email' => 'baru@example.com'])
        ->assertHasNoTableActionErrors();

    expect($user->fresh()->only(['name', 'phone', 'email', 'password']))->toBe(['name' => 'Nama Baru', 'phone' => '6281200000009', 'email' => 'baru@example.com', 'password' => $before]);
});

it('holds a temporary password at the new password page until it is replaced', function () {
    $user = memberWith(['absensi', 'dokumen']);
    $temporary = app(TeamService::class)->issueTemporaryPassword($user);
    $gate = NewPassword::getUrl(panel: 'company', tenant: $this->testCompany);
    $attendance = EmployeeHome::getUrl(panel: 'company', tenant: $this->testCompany);
    guestPanel();
    $this->actingAs($user->fresh());

    $this->get('/absen')->assertRedirect($attendance);
    $this->get('/user/profile')->assertRedirect($gate);
    $this->get('/cetak/kwitansi/1')->assertRedirect($gate);
    $this->get($attendance)->assertRedirect($gate);
    $this->get($gate)->assertOk()->assertSee('Buat kata sandi baru');

    Filament::setTenant($this->testCompany);
    livewire(NewPassword::class)->fillForm(['password' => $temporary, 'password_confirmation' => $temporary])->call('save')->assertHasFormErrors(['password']);
    livewire(NewPassword::class)->fillForm(['password' => 'milik-sendiri-1', 'password_confirmation' => 'beda-lagi-22'])->call('save')->assertHasFormErrors(['password']);
    livewire(NewPassword::class)->fillForm(['password' => 'milik-sendiri-1', 'password_confirmation' => 'milik-sendiri-1'])->call('save')->assertHasNoFormErrors()->assertRedirect($attendance);

    expect($user->fresh()->must_change_password)->toBeFalse()->and(Hash::check('milik-sendiri-1', $user->fresh()->password))->toBeTrue();
    $this->get($attendance)->assertOk();
    $this->get($gate)->assertRedirect();
});

it('logs in with a phone number written in any common way', function (string $typed) {
    $user = memberWith(['absensi']);
    $user->update(['phone' => '6281200000001']);
    guestPanel();

    livewire(Login::class)->fillForm(['email' => $typed, 'password' => 'rahasia-123'])->call('authenticate')->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
})->with(['0812-0000-0001', '+62 812 0000 0001', '81200000001']);

it('never matches accounts without a phone number', function () {
    memberWith(['absensi']);
    guestPanel();

    livewire(Login::class)->fillForm(['email' => 'bukan nomor', 'password' => 'rahasia-123'])->call('authenticate')->assertHasFormErrors(['email']);
    $this->assertGuest();
});

it('tells the owner once when someone forgot a password and never reveals who exists', function () {
    $user = memberWith(['absensi']);
    $before = $user->password;
    guestPanel();

    foreach (['anggota@example.com', 'anggota@example.com', 'tidak-ada@example.com'] as $login) {
        livewire(Login::class)->callAction('forgotPassword', ['login' => $login])->assertHasNoActionErrors()->assertNotified('Permintaan dikirim');
    }

    expect($this->testUser->notifications()->count())->toBe(1)
        ->and($this->testUser->notifications()->first()->data['title'])->toBe('Anggota lupa kata sandi')
        ->and($user->fresh()->password)->toBe($before);
});

it('issues a new temporary password from the employee list', function () {
    $user = memberWith(['dokumen']);
    $issued = livewire(Users::class)->callTableAction('temporaryPassword', $user)->get('issued');

    expect(Hash::check($issued['password'], $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeTrue()
        ->and($issued['whatsapp'])->toBeNull()
        ->and($issued['message'])->toContain('/portal');
    livewire(Users::class)->assertTableActionHidden('temporaryPassword', $this->testUser);
});

it('prints the attendance QR for the owner only', function () {
    config(['app.url' => 'https://192.0.2.10']);
    $this->get('/cetak/qr-absen')->assertOk()->assertSee('192.0.2.10/absen')->assertSee('<svg', false);

    $user = memberWith(['absensi']);
    guestPanel();
    $this->actingAs($user)->get('/cetak/qr-absen')->assertForbidden();
});

it('normalizes phone numbers', fn () => expect(array_map(PhoneNumber::normalize(...), ['0812 3456 7890', '+62 (0)812 3456 7890', '812', 'abc', null]))
    ->toBe(['6281234567890', '6281234567890', null, null, null]));

it('shows the signed-in person in the top bar, not the company', function () {
    $company = $this->testCompany;
    $company->update(['name' => 'Perusahaan Uji']);
    $user = memberWith(['absensi']);
    $user->update(['name' => 'Rina Uji']);

    $page = $this->actingAs($user)->get("/company/{$company->id}/karyawan")->assertOk()->getContent();
    $button = str($page)->after('x-data="panelShiftDropdown"')->before('</button>')->toString();

    expect($button)->toContain('Rina Uji', $user->profile_photo_url)->not->toContain('Perusahaan Uji');
});
