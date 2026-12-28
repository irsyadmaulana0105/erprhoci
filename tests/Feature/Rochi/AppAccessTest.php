<?php

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\AttendancePage;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Users;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\PurchaseOrder;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\TeamService;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    $this->base = "/company/{$this->testCompany->id}";
});

afterEach(fn () => Carbon::setTestNow());

function memberWith(array $apps, string $role = 'editor', string $email = 'anggota@example.com'): User
{
    return app(TeamService::class)->addMember(User::query()->oldest('id')->first(), Filament::getTenant()->fresh(), [
        'name' => 'Anggota', 'email' => $email, 'password' => 'rahasia-123', 'role' => $role, 'apps' => $apps,
    ]);
}

it('opens only the pages of the apps a member was given', function (array $apps, array $open, array $closed) {
    $this->actingAs(memberWith($apps));

    foreach (['ringkasan', ...$open] as $path) {
        $this->get("{$this->base}/{$path}")->assertOk();
    }

    foreach (['pengguna', ...$closed] as $path) {
        $this->get("{$this->base}/{$path}")->assertForbidden();
    }
})->with([
    'dokumen' => [['dokumen'], ['sales/estimates', 'purchase-orders', 'reminders'], ['projects', 'absensi']],
    'proyek' => [['proyek'], ['projects', 'reminders'], ['opex-capex', 'sales/estimates', 'purchase-orders', 'delivery-notes', 'common/offerings', 'reports', 'absensi']],
    'biaya' => [['biaya'], ['opex-capex'], ['sales/estimates', 'projects', 'absensi', 'reminders']],
    'absensi' => [['absensi'], ['absensi'], ['opex-capex', 'sales/estimates', 'purchase-orders', 'projects', 'reminders', 'manage-company']],
    'kosong' => [[], [], ['absensi', 'projects', 'sales/estimates']],
]);

it('keeps printed letters behind the document app', function () {
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);

    $this->get(route('rochi.print.purchase-order', $order->id))->assertOk();
    $this->actingAs(memberWith(['proyek', 'absensi']));
    $this->get(route('rochi.print.purchase-order', $order->id))->assertForbidden();
    $this->postJson(route('rochi.print.update', ['po', $order->id]), ['changes' => []])->assertForbidden();
});

it('shows the owner every app and members only theirs', function () {
    livewire(Overview::class)->assertSee('Buka Dokumen')->assertSee('Buka Tracking proyek')->assertSee('Buka Absensi');

    PurchaseOrder::create(['number' => 'PO-RAHASIA', 'date' => today(), 'expected_date' => today(), 'status' => 'sent', 'currency_code' => 'IDR']);
    livewire(Overview::class)->assertSee('PO-RAHASIA');

    $this->actingAs(memberWith(['proyek']));
    livewire(Overview::class)->assertSee('Buka Tracking proyek')->assertDontSee('Buka Dokumen')->assertDontSee('Buka Absensi')->assertDontSee('PO-RAHASIA');
});

it('gives no access to members added outside the user page', function () {
    $user = memberWith(['dokumen']);
    Employeeship::where('user_id', $user->id)->update(['apps' => null]);

    expect(AppAccess::appsFor($user, $this->testCompany))->toBe([]);
});

it('changes access from the user page', function () {
    $user = memberWith(['absensi']);

    livewire(Users::class)
        ->mountTableAction('changeAccess', $user)
        ->assertTableActionDataSet(['apps' => ['absensi'], 'role' => 'editor'])
        ->setTableActionData(['apps' => ['dokumen', 'proyek'], 'role' => 'admin'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect(AppAccess::appsFor($user, $this->testCompany))->toBe([PortalApp::Documents, PortalApp::Projects])
        ->and($user->fresh()->hasCompanyRole($this->testCompany->fresh(), 'admin'))->toBeTrue();
});

it('sends document reminders only to people who can open them', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-11 09:00', 'Asia/Jakarta')->utc());
    PurchaseOrder::create(['date' => '2026-03-01', 'expected_date' => '2026-03-12', 'status' => 'sent', 'currency_code' => 'IDR']);
    $user = memberWith(['absensi']);

    $this->artisan('rochi:send-reminders')->assertSuccessful();

    expect($this->testUser->notifications()->count())->toBe(1)->and($user->notifications()->count())->toBe(0);
});

it('records one clock-in and one clock-out with server time and place', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-11 07:55', 'Asia/Jakarta')->utc());
    livewire(AttendancePage::class)
        ->assertSee('Absen masuk')
        ->call('clock', 'in', -7.4478, 112.7183, 12.4)
        ->call('clock', 'in', -1, 100, 5)
        ->assertSee('Absen pulang');

    Carbon::setTestNow(Carbon::parse('2026-03-11 17:05', 'Asia/Jakarta')->utc());
    livewire(AttendancePage::class)->call('clock', 'out', -7.45, 112.72, 20)->call('clock', 'out', 0, 0, 1)->assertSee('sudah lengkap');

    $record = Attendance::sole();
    expect($record->date->toDateString())->toBe('2026-03-11')
        ->and($record->in_at->toDateTimeString())->toBe('2026-03-11 00:55:00')
        ->and((float) $record->in_latitude)->toBe(-7.4478)
        ->and($record->in_accuracy)->toBe(12)
        ->and((float) $record->out_latitude)->toBe(-7.45)
        ->and($record->duration())->toBe('9 jam 10 menit');
});

it('closes a night shift on the next day and then allows a new day', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-11 20:00', 'Asia/Jakarta')->utc());
    livewire(AttendancePage::class)->call('clock', 'in', 0, 0, 5);
    Carbon::setTestNow(Carbon::parse('2026-03-12 04:00', 'Asia/Jakarta')->utc());
    livewire(AttendancePage::class)->call('clock', 'out', 0, 0, 5)->assertSee('Absen masuk');
    Carbon::setTestNow(Carbon::parse('2026-03-12 20:00', 'Asia/Jakarta')->utc());
    livewire(AttendancePage::class)->call('clock', 'in', 0, 0, 5);

    expect(Attendance::whereNotNull('out_at')->count())->toBe(1)->and(Attendance::count())->toBe(2);
});

it('refuses attendance without a valid place', function () {
    livewire(AttendancePage::class)->call('clock', 'in', null, null, null)->assertHasErrors(['latitude', 'longitude', 'accuracy']);
    livewire(AttendancePage::class)->call('clock', 'in', 95, 0, 5)->assertHasErrors('latitude');

    expect(Attendance::count())->toBe(0);
});

it('shows the full recap to administrators and only their own to editors', function () {
    $make = fn (User $user) => Attendance::create(['user_id' => $user->id, 'date' => company_today(), 'in_at' => now(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);
    $editor = memberWith(['absensi']);
    $admin = memberWith(['absensi'], 'admin', 'kepala@example.com');
    $records = collect([$this->testUser, $editor, $admin])->map($make);

    livewire(AttendancePage::class)->assertCanSeeTableRecords($records);
    $this->actingAs($admin);
    livewire(AttendancePage::class)->assertCanSeeTableRecords($records);
    $this->actingAs($editor);
    livewire(AttendancePage::class)->assertCanSeeTableRecords([$records[1]])->assertCanNotSeeTableRecords([$records[0], $records[2]]);
});
