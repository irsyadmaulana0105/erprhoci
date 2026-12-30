<?php

use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\AttendanceHistory;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\InternAttendance;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Users;
use App\Models\Common\Client;
use App\Models\Common\Vendor;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\PurchaseOrder;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\BackupStatus;
use App\Services\Rochi\TeamService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    $this->base = "/company/{$this->testCompany->id}";
});

afterEach(fn () => Carbon::setTestNow());

it('opens only the pages of the apps a member was given', function (array $apps, array $open, array $closed) {
    $this->actingAs(memberWith($apps));

    foreach (['portal', ...$open] as $path) {
        $this->get("{$this->base}/{$path}")->assertOk();
    }

    foreach (['pengguna', 'company-profile', ...$closed] as $path) {
        $this->get("{$this->base}/{$path}")->assertForbidden();
    }
})->with([
    'dokumen' => [['dokumen'], ['dokumen/penawaran', 'dokumen/purchase-order', 'dokumen/klien', 'dokumen/pemasok', 'pengingat'], ['proyek', 'karyawan', 'katalog-website']],
    'proyek' => [['proyek'], ['proyek', 'pengingat'], ['opex-capex', 'dokumen/penawaran', 'dokumen/purchase-order', 'dokumen/surat-jalan', 'katalog-website', 'reports', 'karyawan/reimburse']],
    'biaya' => [['biaya'], ['opex-capex'], ['dokumen/penawaran', 'proyek', 'karyawan/kartu-identitas', 'pengingat']],
    'absensi' => [['absensi'], ['karyawan', 'karyawan/tugas', 'karyawan/riwayat', 'karyawan/reimburse', 'karyawan/kartu-identitas', 'karyawan/profil'], ['opex-capex', 'dokumen/penawaran', 'dokumen/purchase-order', 'proyek', 'pengingat', 'manage-company']],
    'kosong' => [[], [], ['karyawan', 'proyek', 'dokumen/penawaran']],
]);

it('gives every app its own short address', function () {
    foreach (['portal' => 'portal', 'dokumen' => 'dokumen/penawaran', 'proyek' => 'proyek', 'karyawan' => 'karyawan', 'absensi' => 'karyawan', 'absen' => 'karyawan', 'opex-capex' => 'opex-capex'] as $short => $page) {
        $this->get("/{$short}")->assertRedirect(url("{$this->base}/{$page}"));
    }

    auth()->logout();
    $this->get('/absensi')->assertRedirect('/company/login');
});

it('sends addresses from before the split to the new ones', function () {
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);

    $this->get("{$this->base}/purchase-orders/{$order->id}/edit?a=1")->assertRedirect("{$this->base}/dokumen/purchase-order/{$order->id}/edit?a=1");
    $this->followingRedirects()->get("{$this->base}/purchase-orders/{$order->id}")->assertOk();

    foreach (['ringkasan', 'sales/estimates/create', 'sales/clients', 'purchases/vendors', 'delivery-notes', 'settings/company-profile', 'projects', 'reminders', 'common/offerings', 'absensi', 'absensi/karyawan', 'absensi/magang', 'karyawan/absen'] as $old) {
        $this->followingRedirects()->get("{$this->base}/{$old}")->assertOk();
    }
});

it('offers the company profile editor to the superadmin, and no catalog', function () {
    $this->get("{$this->base}/portal")->assertOk()->assertSee('/company-profile')->assertDontSee('katalog-website');
    $this->get("{$this->base}/company-profile")->assertOk();
});

it('hides the company profile editor from members', function () {
    $this->actingAs(memberWith(['dokumen']));
    $this->get("{$this->base}/portal")->assertOk()->assertDontSee("{$this->base}/company-profile");
});

it('shows live figures of each app on the portal', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-11 09:00', 'Asia/Jakarta')->utc());
    PurchaseOrder::create(['date' => today(), 'status' => 'sent', 'currency_code' => 'IDR']);
    CashEntry::create(['type' => 'pemasukan', 'date' => '2026-03-02', 'description' => 'DP', 'category' => 'Uji', 'amount' => 300_000_00]);
    CashEntry::create(['type' => 'operasional', 'date' => '2026-03-03', 'description' => 'Listrik', 'category' => 'Uji', 'amount' => 100_000_00]);
    CashEntry::create(['type' => 'pemasukan', 'date' => '2026-02-27', 'description' => 'Bulan lalu', 'category' => 'Uji', 'amount' => 999_000_00]);
    CashEntry::create(['type' => 'reimburse', 'is_paid' => false, 'date' => '2026-02-27', 'description' => 'Bensin', 'category' => 'Uji', 'amount' => 50_000_00]);
    Attendance::create(['user_id' => $this->testUser->id, 'date' => '2026-03-11', 'in_at' => Carbon::parse('2026-03-11 06:00', 'Asia/Jakarta')->utc(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);

    livewire(Overview::class)
        ->assertSee('Selamat pagi')
        ->assertSee('1 menunggu barang')
        ->assertSee('Aturan absen')
        ->assertSee('orang absen masuk')
        ->assertViewHas('day', fn (array $day) => $day['from'] === 25.0 && $day['until'] === null)
        ->assertViewHas('present', 1)
        ->assertViewHas('cash', fn (array $cash) => array_column($cash['months'], 'in') === [0, 0, 0, 0, 999_000_00, 300_000_00]
                    && array_column($cash['months'], 'out') === [0, 0, 0, 0, 0, 100_000_00]
                    && $cash['difference'] === 200_000_00 && $cash['top'] === 1_000_000_00 && str_contains((string) $cash['unpaid'], '50'));

    $this->actingAs(memberWith(['proyek']));
    livewire(Overview::class)->assertViewHas('cash', null)->assertViewHas('day', null)->assertViewHas('documents', []);
});

it('shortens money for the cards', function (int $cents, string $text) {
    expect(Overview::shortMoney($cents))->toBe($text);
})->with([[0, '0'], [85_000_00, '85 rb'], [20_500_000_00, '20,5 jt'], [-4_000_000_00, '-4 jt'], [1_000_000_000_00, '1 M']]);

it('keeps printed letters behind the document app', function () {
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);

    $this->get(route('rochi.print.purchase-order', $order->id))->assertOk();
    $this->actingAs(memberWith(['proyek', 'absensi']));
    $this->get(route('rochi.print.purchase-order', $order->id))->assertForbidden();
    $this->postJson(route('rochi.print.update', ['po', $order->id]), ['changes' => []])->assertForbidden();
});

it('shows the owner every app and members only theirs', function () {
    livewire(Overview::class)->assertSeeHtml('id="app-dokumen"')->assertSeeHtml('id="app-proyek"')->assertSeeHtml('id="app-karyawan"')->assertSeeHtml('id="app-opex-capex"');

    PurchaseOrder::create(['number' => 'PO-RAHASIA', 'date' => today(), 'expected_date' => today(), 'status' => 'sent', 'currency_code' => 'IDR']);
    livewire(Overview::class)->assertSee('PO-RAHASIA');

    $this->actingAs(memberWith(['proyek']));
    livewire(Overview::class)->assertSeeHtml('id="app-proyek"')->assertDontSeeHtml('id="app-dokumen"')->assertDontSeeHtml('id="app-karyawan"')->assertDontSeeHtml('id="app-opex-capex"')->assertDontSee('PO-RAHASIA');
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
        ->setTableActionData(['apps' => ['dokumen', 'proyek'], 'role' => 'admin', 'member_type' => 'magang'])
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
    $this->actingAs(memberWith(['absensi']));
    Carbon::setTestNow(Carbon::parse('2026-03-11 07:55', 'Asia/Jakarta')->utc());
    livewire(EmployeeHome::class)
        ->assertSee('Absen masuk')
        ->call('clock', 'in', -7.4478, 112.7183, 12.4)
        ->call('clock', 'in', -1, 100, 5)
        ->assertSee('Absen pulang');

    Carbon::setTestNow(Carbon::parse('2026-03-11 17:05', 'Asia/Jakarta')->utc());
    livewire(EmployeeHome::class)->call('clock', 'out', -7.45, 112.72, 20)->call('clock', 'out', 0, 0, 1)->assertSee('sudah lengkap');

    $record = Attendance::sole();
    expect($record->date->toDateString())->toBe('2026-03-11')
        ->and($record->in_at->toDateTimeString())->toBe('2026-03-11 00:55:00')
        ->and((float) $record->in_latitude)->toBe(-7.4478)
        ->and($record->in_accuracy)->toBe(12)
        ->and((float) $record->out_latitude)->toBe(-7.45)
        ->and($record->duration())->toBe('9 jam 10 menit');
});

it('closes a night shift on the next day and then allows a new day', function () {
    $this->actingAs(memberWith(['absensi']));
    Carbon::setTestNow(Carbon::parse('2026-03-11 20:00', 'Asia/Jakarta')->utc());
    livewire(EmployeeHome::class)->call('clock', 'in', 0, 0, 5);
    Carbon::setTestNow(Carbon::parse('2026-03-12 04:00', 'Asia/Jakarta')->utc());
    livewire(EmployeeHome::class)->assertSee('Masuk kemarin')->assertSee('Absen pulang dulu')->call('clock', 'out', 0, 0, 5)->assertSee('Absen masuk')->assertDontSee('Masuk kemarin');
    Carbon::setTestNow(Carbon::parse('2026-03-12 20:00', 'Asia/Jakarta')->utc());
    livewire(EmployeeHome::class)->call('clock', 'in', 0, 0, 5);

    expect(Attendance::whereNotNull('out_at')->count())->toBe(1)->and(Attendance::count())->toBe(2);
});

it('refuses attendance without a valid place', function () {
    livewire(EmployeeHome::class)->call('clock', 'in', null, null, null)->assertHasErrors(['latitude', 'longitude', 'accuracy']);
    livewire(EmployeeHome::class)->call('clock', 'in', 95, 0, 5)->assertHasErrors('latitude');

    expect(Attendance::count())->toBe(0);
});

it('separates the recap of employees and interns, for administrators only', function () {
    $make = fn (User $user, string $type) => Attendance::create(['user_id' => $user->id, 'member_type' => $type, 'date' => company_today(), 'in_at' => now(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);
    $employee = memberWith(['absensi']);
    $intern = memberWith(['absensi'], 'editor', 'magang@example.com', 'magang');
    memberWith(['absensi'], 'editor', 'telat@example.com', 'magang')->update(['name' => 'Telat Absen']);
    $admin = memberWith(['absensi'], 'admin', 'kepala@example.com');
    [$first, $second] = [$make($employee, 'karyawan'), $make($intern, 'magang')];

    foreach ([$this->testUser, $admin->fresh()] as $viewer) {
        // Berganti pengguna di sesi yang sama dianggap kata sandi berubah.
        session()->forget('password_hash_web');
        $this->actingAs($viewer);
        livewire(EmployeeAttendance::class)->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second]);
        livewire(InternAttendance::class)->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first])->assertSee('1 dari 2 orang')->assertSee('Belum: Telat Absen');
        $this->get("{$this->base}/karyawan/rekap-magang")->assertOk();
    }

    session()->forget('password_hash_web');
    $this->actingAs($intern->fresh());
    livewire(AttendanceHistory::class)->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
    $this->get("{$this->base}/karyawan/rekap-karyawan")->assertForbidden();
    $this->get("{$this->base}/karyawan/rekap-magang")->assertForbidden();
    $this->get("{$this->base}/karyawan/bagi-tugas")->assertForbidden();
});

it('asks interns for a daily journal and lets nobody else write it', function () {
    $intern = memberWith(['absensi'], 'editor', 'magang@example.com', 'magang');
    $this->actingAs($intern->fresh());
    $journal = ['activity' => 'Merapikan katalog', 'learning' => 'Cara memberi kode barang', 'obstacle' => 'Tiga foto belum ada'];

    livewire(EmployeeHome::class)
        ->assertSee('Magang (MagangHub)')
        ->assertDontSee('Jurnal MagangHub')
        ->call('clock', 'in', 0, 0, 5)
        ->assertSee('Jurnal MagangHub')
        ->callAction('journal', ['activity' => 'Saja'])
        ->assertHasActionErrors(['learning', 'obstacle']);
    livewire(EmployeeHome::class)->callAction('journal', $journal)->assertHasNoActionErrors()->assertSee('Merapikan katalog');

    $record = Attendance::sole();
    expect($record->only(array_keys($journal)))->toBe($journal)->and($record->member_type)->toBe(MemberType::Intern);

    $this->actingAs($this->testUser);
    livewire(InternAttendance::class)->assertSee('Merapikan katalog')->mountTableAction('journal', $record)->call('callMountedTableAction')->assertForbidden();
    expect($record->fresh()->activity)->toBe('Merapikan katalog');
});

it('shows no journal to employees and moves today when the status changes', function () {
    $user = memberWith(['absensi']);
    $this->actingAs($user->fresh());
    livewire(EmployeeHome::class)->call('clock', 'in', 0, 0, 5)->assertDontSee('Jurnal MagangHub');

    app(TeamService::class)->changeAccess($this->testCompany, $user, 'editor', ['absensi'], MemberType::Intern);
    livewire(EmployeeHome::class)->assertSee('Jurnal MagangHub');
});

it('lets only the superadmin correct a forgotten clock-out', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-12 09:00', 'Asia/Jakarta')->utc());
    $user = memberWith(['absensi']);
    $admin = memberWith(['absensi'], 'admin', 'kepala@example.com');
    $record = Attendance::create(['user_id' => $user->id, 'date' => '2026-03-11', 'in_at' => Carbon::parse('2026-03-11 08:00', 'Asia/Jakarta')->utc(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);

    $this->actingAs($admin->fresh());
    livewire(EmployeeAttendance::class)->assertTableActionHidden('correct', $record);

    $this->actingAs($this->testUser);
    livewire(EmployeeAttendance::class)
        ->callTableAction('correct', $record, ['in_at' => '2026-03-11 08:00', 'out_at' => '2026-03-11 07:00', 'reason' => 'Lupa'])
        ->assertHasTableActionErrors(['out_at'])
        ->setTableActionData(['out_at' => '2026-03-11 17:00'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertSee('Diisi superadmin');

    expect($record->fresh())->out_at->toDateTimeString()->toBe('2026-03-11 10:00:00')->in_at->toDateTimeString()->toBe('2026-03-11 01:00:00')->correction->toContain('12/03/2026: Lupa');

    $this->actingAs($user->fresh());
    livewire(AttendanceHistory::class)->assertSee('Lupa')->assertTableActionHidden('correct', $record->fresh());
});

it('puts a close button inside the side menu', function () {
    $this->get("/company/{$this->testCompany->id}/karyawan")->assertOk()->assertSeeInOrder(['fi-sidebar-header', 'sidebar-close', 'fi-sidebar-nav-groups'], false);
});

it('keeps settings and the old accounting pages for the superadmin', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);
    $vendor = Vendor::factory()->create(['company_id' => $this->testCompany->id]);
    $closed = [
        'dokumen/pengaturan', 'dokumen/pengaturan/company-profile', 'dokumen/pengaturan/localization', 'dokumen/pengaturan/company-default',
        'dokumen/pengaturan/currencies', 'dokumen/pengaturan/adjustments', 'dokumen/pengaturan/document-defaults',
        'reports', 'reports/income-statement', 'accounting/transactions', 'accounting/budgets', 'accounting/chart', 'banking/accounts',
        'hr/departments', 'sales/invoices', 'sales/recurring-invoices', 'purchases/bills', 'services/connected-accounts', 'services/live-currency', 'manage-company',
    ];

    $this->get("{$this->base}/dokumen/penawaran")->assertOk()->assertSee('Pengaturan perusahaan');
    $this->get("{$this->base}/dokumen/pengaturan/localization")->assertOk();
    $this->get("{$this->base}/reports")->assertOk();

    $this->actingAs(memberWith(['dokumen'], 'admin')->fresh());
    session()->forget('password_hash_web');

    foreach ($closed as $path) {
        expect($this->get("{$this->base}/{$path}")->status())->toBe(403, $path);
    }

    $this->get(route('documents.print', ['invoice', 1]))->assertForbidden();
    $this->get("{$this->base}/dokumen/penawaran")->assertOk()->assertDontSee('Pengaturan perusahaan');
    $this->get("{$this->base}/dokumen/klien/{$client->id}")->assertOk()->assertSee('Buat penawaran')->assertDontSee('sales/invoices');
    $this->get("{$this->base}/dokumen/pemasok/{$vendor->id}")->assertOk()->assertDontSee('purchases/bills');
});

it('lets only the superadmin add attendance that was missed', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-12 09:00', 'Asia/Jakarta')->utc());
    $user = memberWith(['absensi']);
    $admin = memberWith(['absensi'], 'admin', 'kepala@example.com');
    EmployeeSetting::create(['in_time' => '08:00', 'out_time' => '17:00']);
    $data = ['user_id' => $user->id, 'in_at' => '2026-03-11 08:20', 'out_at' => '2026-03-11 17:00', 'reason' => 'HP rusak'];

    $this->actingAs($admin->fresh());
    livewire(EmployeeAttendance::class)->assertActionHidden('record');
    expect(fn () => app(AttendanceService::class)->record($admin->fresh(), $user, MemberType::Employee, now(), null, 'x'))->toThrow(HttpException::class);

    session()->forget('password_hash_web');
    $this->actingAs($this->testUser);
    livewire(EmployeeAttendance::class)->callAction('record', [...$data, 'in_at' => '2026-03-12 09:30', 'out_at' => null])->assertHasActionErrors(['in_at']);
    livewire(EmployeeAttendance::class)->callAction('record', [...$data, 'reason' => ''])->assertHasActionErrors(['reason']);
    livewire(EmployeeAttendance::class)->callAction('record', [...$data, 'user_id' => $this->testUser->id])->assertHasActionErrors(['user_id']);
    livewire(EmployeeAttendance::class)->callAction('record', $data)->assertHasNoActionErrors()->assertSee('Diisi superadmin');
    livewire(EmployeeAttendance::class)->callAction('record', $data)->assertNotified('Anggota sudah punya absen di tanggal ini. Pakai Koreksi jam di tabel.');

    expect(Attendance::sole())
        ->user_id->toBe($user->id)
        ->date->toDateString()->toBe('2026-03-11')
        ->in_at->toDateTimeString()->toBe('2026-03-11 01:20:00')
        ->out_at->toDateTimeString()->toBe('2026-03-11 10:00:00')
        ->late_minutes->toBe(20)
        ->in_latitude->toBeNull()
        ->correction->toContain('Ditambahkan', '12/03/2026: HP rusak');

    // Yang ditambahkan jam 09.00 hari ini tetap bisa absen pulang sendiri.
    livewire(EmployeeAttendance::class)->callAction('record', [...$data, 'in_at' => '2026-03-12 09:00', 'out_at' => null])->assertHasNoActionErrors();
    session()->forget('password_hash_web');
    $this->actingAs($user->fresh());
    livewire(AttendanceHistory::class)->assertSee('HP rusak');
    livewire(EmployeeHome::class)->assertSee('Absen pulang')->call('clock', 'out', 0, 0, 5)->assertSee('sudah lengkap');
});

it('tells the superadmin when the backup needs attention', function (?array $status, ?string $text, ?bool $isProblem) {
    Carbon::setTestNow(Carbon::parse('2026-03-12 09:00', 'Asia/Jakarta')->utc());
    $member = memberWith(['absensi']);
    $path = storage_path('app/backup.json');
    File::ensureDirectoryExists(dirname($path));
    $status === null ? File::delete($path) : File::put($path, json_encode($status));

    try {
        expect(BackupStatus::current()['isProblem'] ?? null)->toBe($isProblem);
        $text === null ? livewire(Overview::class)->assertDontSee('Backup') : livewire(Overview::class)->assertSee($text);
        session()->forget('password_hash_web');
        $this->actingAs($member->fresh());
        livewire(Overview::class)->assertDontSee('Backup');
    } finally {
        File::delete($path);
    }
})->with([
    'belum dipakai' => [null, null, null],
    'aman' => [['at' => '2026-03-11T18:15:00Z', 'second' => 'ok'], 'Backup terakhir 12 Maret 2026, 01.15. Salinan keduanya ada di disk lain.', false],
    'satu disk' => [['at' => '2026-03-11T18:15:00Z', 'second' => 'none'], 'Salinannya baru ada di server ini', true],
    'disk kedua lepas' => [['at' => '2026-03-11T18:15:00Z', 'second' => 'failed'], 'Salinan ke disk kedua gagal', true],
    'terlewat' => [['at' => '2026-03-09T18:15:00Z', 'second' => 'ok'], 'Backup setelah itu gagal', true],
    'rusak' => [['at' => []], 'Catatan backup tidak bisa dibaca', true],
]);
