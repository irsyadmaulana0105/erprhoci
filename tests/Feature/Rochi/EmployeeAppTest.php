<?php

use App\Filament\Company\Pages\Rochi\AttendanceHistory;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\EmployeeProfile;
use App\Filament\Company\Pages\Rochi\IdentityCard;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Reimbursements;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Company\Resources\Rochi\CashEntryResource\Pages\ManageCashEntries;
use App\Filament\Pages\Auth\Login;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\CashEntry;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\ReimbursementService;
use App\Services\Rochi\TeamService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    useRupiah($this->testCompany);
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    $this->employee = app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), [
        'name' => 'Sari Uji', 'email' => 'sari@example.com', 'password' => 'rahasia-123', 'role' => 'editor', 'apps' => ['absensi'], 'job_title' => 'Teknisi', 'employee_number' => 'K-07',
    ]);
    $this->loginAs = function (User $user) {
        session()->forget('password_hash_web');
        $this->actingAs($user->fresh());
    };
});

afterEach(function () {
    Carbon::setTestNow();
    CompanySettingsService::invalidateSettings($this->testCompany->id);
});

function requestReimbursement(array $data = []): void
{
    livewire(Reimbursements::class)
        ->callAction('submit', ['description' => 'Bensin ke lokasi', 'amount' => '150.000', 'date' => company_today()->toDateString(), 'category' => 'Transportasi', ...$data])
        ->assertHasNoActionErrors();
}

it('sends a reimbursement to the cash book and tells the employee when it is paid', function () {
    Storage::fake('local');
    ($this->loginAs)($this->employee);
    requestReimbursement(['receipt' => UploadedFile::fake()->image('nota.jpg')]);

    $entry = CashEntry::sole();
    expect($entry)->type->value->toBe('reimburse')->is_paid->toBeFalse()->amount->toBe(15_000_000)->paid_to->toBe('Sari Uji')->requested_by->toBe($this->employee->id);
    Storage::disk('local')->assertExists($entry->receipt);
    expect($this->testUser->notifications()->sole()->data['title'])->toBe('Reimburse dari Sari Uji');

    ($this->loginAs)($this->testUser);
    livewire(ManageCashEntries::class)
        ->assertTableActionHidden('markAsPaid', $entry)
        ->callTableAction('approve', $entry, ['amount' => '200.000'])->assertHasTableActionErrors(['amount'])
        ->setTableActionData(['amount' => '120.000'])->callMountedTableAction()->assertHasNoTableActionErrors();
    expect($entry->fresh())->amount->toBe(12_000_000)->requested_amount->toBe(15_000_000)->is_paid->toBeFalse()->approved_by->toBe($this->testUser->id);
    $this->get("/cetak/kwitansi/{$entry->id}")->assertNotFound();

    livewire(ManageCashEntries::class)->callTableAction('markAsPaid', $entry->fresh(), ['transfer_proof' => UploadedFile::fake()->image('transfer.jpg')])->assertHasNoTableActionErrors();

    expect($entry->fresh())->is_paid->toBeTrue()->transfer_proof->not->toBeNull()
        ->and($this->employee->notifications()->get()->pluck('data.title')->sort()->values()->all())->toBe(['Reimburse disetujui', 'Reimburse sudah diganti']);
    $this->get("/cetak/kwitansi/{$entry->id}")->assertOk()->assertSee('Seratus dua puluh ribu rupiah')->assertSee('Sari Uji');
    ($this->loginAs)($this->employee);
    livewire(Reimbursements::class)->assertSee('Sudah diganti')->assertSee('Diajukan')->assertTableActionHidden('cancel', $entry->fresh());
    $this->get("/cetak/kwitansi/{$entry->id}")->assertOk();
});

it('does not let a cash keeper decide on their own request', function () {
    $keeper = memberWith(['absensi', 'biaya'], 'admin', 'kas@example.com');
    ($this->loginAs)($keeper);
    requestReimbursement();
    $own = CashEntry::sole();
    $service = app(ReimbursementService::class);

    livewire(ManageCashEntries::class)
        ->assertTableActionHidden('approve', $own)
        ->assertTableActionHidden('markAsPaid', $own)
        ->assertTableActionHidden('reject', $own)
        ->assertTableActionHidden('delete', $own);

    foreach ([fn () => $service->approve($keeper, $own, 100), fn () => $service->pay($keeper, $own), fn () => $service->reject($keeper, $own, 'x')] as $attempt) {
        expect($attempt)->toThrow(HttpException::class);
    }

    ($this->loginAs)($this->testUser);
    livewire(ManageCashEntries::class)->callTableAction('approve', $own, ['amount' => '150.000'])->assertHasNoTableActionErrors();
    ($this->loginAs)($keeper);
    livewire(ManageCashEntries::class)->assertTableActionHidden('markAsPaid', $own->fresh())->assertTableActionHidden('reject', $own->fresh());
    expect(fn () => $service->pay($keeper, $own->fresh()))->toThrow(HttpException::class);

    ($this->loginAs)($this->testUser);
    livewire(ManageCashEntries::class)->callTableAction('markAsPaid', $own->fresh())->assertHasNoTableActionErrors();
    expect($own->fresh()->is_paid)->toBeTrue()->and(fn () => $service->pay($this->testUser, $own->fresh()))->toThrow(HttpException::class);
});

it('locks the amount and payment of a request in the edit form', function () {
    ($this->loginAs)($this->employee);
    requestReimbursement();
    $entry = CashEntry::sole();
    $before = $entry->only(['type', 'amount', 'is_paid', 'paid_to', 'description']);

    foreach ([memberWith(['biaya'], 'admin', 'kas@example.com'), $this->testUser] as $keeper) {
        ($this->loginAs)($keeper);
        livewire(ManageCashEntries::class)
            ->mountTableAction('edit', $entry)
            ->assertSee('Ini pengajuan karyawan')
            ->setTableActionData(['type' => 'operasional', 'amount' => '900.000', 'is_paid' => true, 'paid_to' => 'Orang Lain', 'description' => 'Diganti', 'category' => 'Bensin', 'notes' => 'Dicek'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        expect($entry->fresh()->only(array_keys($before)))->toEqual($before)->and($entry->fresh())->category->toBe('Bensin')->notes->toBe('Dicek');
    }

    livewire(ManageCashEntries::class)->assertTableActionVisible('delete', $entry);
});

it('keeps a rejected request out of the totals and shows the reason', function () {
    ($this->loginAs)($this->employee);
    requestReimbursement();
    $entry = CashEntry::sole();

    ($this->loginAs)($this->testUser);
    livewire(ManageCashEntries::class)->callTableAction('reject', $entry, ['reason' => 'Bukan untuk pekerjaan'])->assertHasNoTableActionErrors();
    livewire(Overview::class)->assertViewHas('cash', fn (array $cash) => $cash['unpaid'] === null);

    ($this->loginAs)($this->employee);
    livewire(Reimbursements::class)->assertSee('Ditolak')->assertSee('Bukan untuk pekerjaan')->assertTableActionHidden('cancel', $entry->fresh());
});

it('lets employees cancel only their own waiting request', function () {
    $other = CashEntry::create(['type' => 'reimburse', 'is_paid' => false, 'date' => today(), 'description' => 'Milik orang lain', 'category' => 'Makan', 'amount' => 100, 'requested_by' => $this->testUser->id]);
    ($this->loginAs)($this->employee);
    requestReimbursement();
    $own = CashEntry::where('requested_by', $this->employee->id)->sole();

    livewire(Reimbursements::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$other])->callTableAction('cancel', $own);

    expect(CashEntry::pluck('id')->all())->toBe([$other->id]);
});

it('refuses an empty amount or a future date', function () {
    ($this->loginAs)($this->employee);
    livewire(Reimbursements::class)
        ->callAction('submit', ['description' => 'x', 'amount' => '0', 'date' => company_today()->addDay()->toDateString(), 'category' => 'Makan'])
        ->assertHasActionErrors(['amount', 'date']);

    expect(CashEntry::count())->toBe(0);
});

it('shows a month calendar of only your own attendance', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-11 17:00', 'Asia/Jakarta')->utc());
    $make = fn (User $user, string $date) => Attendance::create(['user_id' => $user->id, 'date' => $date, 'in_at' => Carbon::parse("{$date} 08:00", 'Asia/Jakarta')->utc(), 'out_at' => Carbon::parse("{$date} 16:30", 'Asia/Jakarta')->utc(), 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);
    [$tenth, $second, $february, $other] = [$make($this->employee, '2026-03-10'), $make($this->employee, '2026-03-02'), $make($this->employee, '2026-02-27'), $make($this->testUser, '2026-03-10')];
    ($this->loginAs)($this->employee);

    livewire(EmployeeHome::class)->assertSee('2 hari')->assertSee('17 jam')->assertSee('Absen masuk');

    livewire(AttendanceHistory::class)
        ->assertSee('Maret 2026')
        ->assertCanSeeTableRecords([$tenth, $second])->assertCanNotSeeTableRecords([$february, $other])
        ->assertViewHas('blanks', 6)
        ->call('showDay', 10)->assertCanSeeTableRecords([$tenth])->assertCanNotSeeTableRecords([$second])
        ->call('showDay', 10)->assertCanSeeTableRecords([$second])
        ->call('nextMonth')->assertSee('April 2026')->call('previousMonth')
        ->call('previousMonth')->assertSee('Februari 2026')->assertCanSeeTableRecords([$february])
        ->call('showDay', 31)->assertNotFound();
});

it('shows the identity card with details from the superadmin', function () {
    ($this->loginAs)($this->employee);
    livewire(IdentityCard::class)->assertSee('Sari Uji')->assertSee('Teknisi')->assertSee('K-07')->assertSee('Belum ada foto')->assertDontSee('belum diisi');

    ($this->loginAs)($this->testUser);
    livewire(Users::class)
        ->mountTableAction('changeAccess', $this->employee)
        ->assertTableActionDataSet(['job_title' => 'Teknisi', 'employee_number' => 'K-07'])
        ->setTableActionData(['job_title' => 'Kepala teknisi'])
        ->callMountedTableAction()->assertHasNoTableActionErrors();

    ($this->loginAs)($this->employee);
    livewire(IdentityCard::class)->assertSee('Kepala teknisi');
});

it('updates the own profile, photo and password', function () {
    Storage::fake('public');
    ($this->loginAs)($this->employee);

    livewire(EmployeeProfile::class)
        ->fillForm(['name' => 'Sari Baru', 'profile_photo_path' => UploadedFile::fake()->image('foto.jpg')])
        ->call('save')->assertHasNoFormErrors();
    $user = $this->employee->fresh();
    expect($user->name)->toBe('Sari Baru')->and($user->email)->toBe('sari@example.com');
    Storage::disk('public')->assertExists($user->profile_photo_path);

    $new = ['password' => 'sandi-baru-9', 'password_confirmation' => 'sandi-baru-9'];
    livewire(EmployeeProfile::class)->callAction('changePassword', ['current_password' => 'salah', ...$new])->assertHasActionErrors(['current_password']);
    livewire(EmployeeProfile::class)->callAction('changePassword', ['current_password' => 'rahasia-123', ...$new])->assertHasNoActionErrors();
    expect(Hash::check('sandi-baru-9', $user->fresh()->password))->toBeTrue();
    $this->get("/company/{$this->testCompany->id}/karyawan")->assertOk()->assertSee('Ganti aplikasi')->assertSee('Keluar');
});

it('logs in from the two sided page', function () {
    auth()->logout();
    $this->get('/company/login')->assertOk()->assertSee('Masuk ke portal')->assertSee('Aplikasi karyawan');

    livewire(Login::class)->fillForm(['email' => 'sari@example.com', 'password' => 'salah'])->call('authenticate')->assertHasFormErrors(['email']);
    livewire(Login::class)->fillForm(['email' => 'sari@example.com', 'password' => 'rahasia-123'])->call('authenticate')->assertHasNoFormErrors()
        ->assertRedirect("/company/{$this->testCompany->id}/portal");
    expect(auth()->id())->toBe($this->employee->id);
    $this->get('/company')->assertRedirect("/company/{$this->testCompany->id}/portal");
});

it('lists every app in the portal menu and the employee list to the superadmin only', function () {
    livewire(Overview::class)->assertSeeHtmlInOrder(['id="app-dokumen"', 'id="app-karyawan"', 'id="app-proyek"', 'id="app-opex-capex"', 'id="app-pengguna"']);
    livewire(Users::class)->assertSee('Data karyawan')->assertSee('Teknisi')->assertSee('K-07');

    ($this->loginAs)($this->employee);
    livewire(Overview::class)->assertSeeHtml('id="app-karyawan"')->assertDontSeeHtml('id="app-dokumen"')->assertDontSeeHtml('id="app-pengguna"');
});
