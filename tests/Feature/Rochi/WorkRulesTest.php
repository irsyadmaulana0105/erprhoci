<?php

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveStatus;
use App\Filament\Company\Pages\Rochi\AttendanceHistory;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\EmployeeSettings;
use App\Filament\Company\Pages\Rochi\Holidays;
use App\Filament\Company\Pages\Rochi\LeaveApprovals;
use App\Filament\Company\Pages\Rochi\LeaveRequests;
use App\Filament\Company\Pages\Rochi\MonthlyRecap;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Company\Pages\Rochi\WorkCertificates;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\Holiday;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\WorkCertificate;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\TeamService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use Wallo\FilamentCompanies\Contracts\DeletesUsers;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    $this->at = fn (string $time) => Carbon::setTestNow(Carbon::parse($time, 'Asia/Jakarta')->utc());
    // 2 Maret 2026 hari Senin.
    ($this->at)('2026-03-02 07:00');
    $this->add = fn (string $name, string $role = 'editor', string $type = 'karyawan') => app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), [
        'name' => $name, 'email' => strtolower($name) . '@example.com', 'password' => 'rahasia-123', 'role' => $role, 'apps' => ['absensi'], 'member_type' => $type,
    ]);
    $this->employee = ($this->add)('Sari');
    $this->loginAs = function (User $user) {
        session()->forget('password_hash_web');
        $this->actingAs($user->fresh());
    };
    $this->base = "/company/{$this->testCompany->id}/karyawan";
});

afterEach(function () {
    Carbon::setTestNow();
    CompanySettingsService::invalidateSettings($this->testCompany->id);
});

function schedule(array $data = []): void
{
    EmployeeSetting::current()->fill(['in_time' => '08:00', 'out_time' => '17:00', 'tolerance' => 10, 'counts_from' => '2026-03-02', ...$data])->save();
}

function clockIn(): ?int
{
    livewire(EmployeeHome::class)->call('clock', 'in', -7.4, 112.7, 10);

    return Attendance::query()->latest('id')->first()->late_minutes;
}

it('counts late from the start of work once the tolerance has passed', function (string $time, ?int $late) {
    schedule();
    Holiday::create(['date' => '2026-03-19', 'name' => 'Nyepi']);
    ($this->at)($time);
    ($this->loginAs)($this->employee);

    expect(clockIn())->toBe($late);
})->with([
    'lebih awal' => ['2026-03-03 07:40', 0],
    'dalam toleransi' => ['2026-03-03 08:10', 0],
    'lewat toleransi' => ['2026-03-03 08:11', 11],
    'hari Sabtu' => ['2026-03-07 10:00', null],
    'hari libur' => ['2026-03-19 10:00', null],
]);

it('uses the hours of interns and leaves late empty without a schedule', function () {
    ($this->at)('2026-03-03 08:45');
    ($this->loginAs)($this->employee);
    expect(clockIn())->toBeNull();

    schedule(['intern_in_time' => '09:00']);
    ($this->loginAs)(($this->add)('Dewi', type: 'magang'));
    expect(clockIn())->toBe(0);
});

it('recalculates late when the superadmin corrects the time', function () {
    schedule();
    ($this->at)('2026-03-03 09:00');
    ($this->loginAs)($this->employee);
    expect(clockIn())->toBe(60);
    livewire(EmployeeHome::class)->assertSee('Terlambat 1 jam')->assertSee('08:00 - 17:00');

    ($this->loginAs)($this->testUser);
    livewire(EmployeeAttendance::class)->callTableAction('correct', Attendance::sole(), ['in_at' => '2026-03-03 08:00:00', 'out_at' => null, 'reason' => 'HP mati'])->assertHasNoTableActionErrors();
    expect(Attendance::sole()->late_minutes)->toBe(0);
});

it('gives every day of the month the right status', function () {
    schedule();
    Holiday::create(['date' => '2026-03-05', 'name' => 'Libur perusahaan']);
    ($this->at)('2026-03-03 08:30');
    ($this->loginAs)($this->employee);
    clockIn();
    LeaveRequest::create(['user_id' => $this->employee->id, 'type' => 'sakit', 'start_date' => '2026-03-04', 'end_date' => '2026-03-09', 'reason' => 'Demam', 'status' => 'disetujui']);
    LeaveRequest::create(['user_id' => $this->employee->id, 'type' => 'cuti', 'start_date' => '2026-03-10', 'end_date' => '2026-03-10', 'reason' => 'x', 'status' => 'ditolak']);
    ($this->at)('2026-03-11 09:00');

    $days = livewire(AttendanceHistory::class)->assertSee('Libur perusahaan')->viewData('days');
    $statuses = $days->mapWithKeys(fn (array $day) => [$day['number'] => $day['status']?->value])->take(12)->all();

    expect($statuses)->toBe([1 => 'libur', 2 => 'alpa', 3 => 'terlambat', 4 => 'sakit', 5 => 'libur', 6 => 'sakit', 7 => 'libur', 8 => 'libur', 9 => 'sakit', 10 => 'alpa', 11 => null, 12 => null]);

    ($this->loginAs)($this->testUser);
    $row = livewire(MonthlyRecap::class)->assertSee('Sari')->viewData('rows')->sole();
    expect($row)->toMatchArray(['hadir' => 1, 'terlambat' => 1, 'lateMinutes' => 30, 'sakit' => 3, 'cuti' => 0, 'alpa' => 2]);

    $this->employee->update(['name' => '=1+1']);
    $download = livewire(MonthlyRecap::class)->call('export')->assertFileDownloaded('rekap-absen-2026-03.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'uji');
    file_put_contents($path, base64_decode($download->effects['download']['content']));
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[$sheet->getName()] = array_map(fn ($line) => $line->toArray(), iterator_to_array($sheet->getRowIterator(), false));
    }
    $reader->close();
    unlink($path);

    expect(array_keys($sheets))->toBe(['Rekap', 'Harian'])
        ->and(array_slice($sheets['Rekap'][1], 0, 10))->toEqual(['=1+1', 'Karyawan RHOCI', 1, 1, 30, 0, 3, 0, 0, 2])
        ->and($sheets['Harian'])->toHaveCount(7)
        ->and($sheets['Harian'][2])->toContain('Terlambat', 'Belum absen pulang');
});

it('does not mark days before the schedule or before joining as absent', function () {
    schedule(['counts_from' => '2026-03-10']);
    ($this->at)('2026-03-12 09:00');
    $late = ($this->add)('Baru');
    ($this->loginAs)($this->testUser);

    expect(livewire(MonthlyRecap::class)->viewData('rows')->pluck('alpa', 'name')->all())->toBe(['Baru' => 0, 'Sari' => 2]);
    ($this->loginAs)($late);
    $this->get("{$this->base}/rekap-bulanan")->assertForbidden();
});

it('sends leave to the superadmin and tells the employee the decision', function () {
    ($this->loginAs)($this->employee);
    $data = ['type' => 'izin', 'start_date' => '2026-03-03', 'end_date' => '2026-03-04', 'reason' => 'Acara keluarga'];
    livewire(LeaveRequests::class)->callAction('submit', [...$data, 'end_date' => '2026-03-02'])->assertHasActionErrors(['end_date']);
    livewire(LeaveRequests::class)->callAction('submit', $data)->assertHasNoActionErrors();
    livewire(LeaveRequests::class)->callAction('submit', [...$data, 'start_date' => '2026-03-04', 'end_date' => '2026-03-06'])->assertHasActionErrors(['start_date']);

    $leave = LeaveRequest::sole();
    expect($leave)->status->toBe(LeaveStatus::Pending)->user_id->toBe($this->employee->id)
        ->and($this->testUser->notifications()->sole()->data['title'])->toBe('Izin dari Sari');
    $this->get("{$this->base}/persetujuan-izin")->assertForbidden();

    ($this->loginAs)($this->testUser);
    livewire(LeaveApprovals::class)->assertCanSeeTableRecords([$leave])
        ->callTableAction('reject', $leave, ['note' => ''])->assertHasTableActionErrors(['note']);
    livewire(LeaveApprovals::class)->callTableAction('approve', $leave)->assertHasNoTableActionErrors();
    expect($leave->fresh())->status->toBe(LeaveStatus::Approved)->decided_by->toBe($this->testUser->id)
        ->and($this->employee->notifications()->sole()->data['title'])->toBe('Izin Anda disetujui');

    ($this->at)('2026-03-03 10:00');
    livewire(EmployeeAttendance::class)->assertSee('Sakit, izin, atau cuti: Sari');
    ($this->loginAs)($this->employee);
    livewire(LeaveRequests::class)->assertTableActionHidden('cancel', $leave->fresh());
});

it('does not let an administrator approve their own leave', function () {
    $admin = ($this->add)('Admin', 'admin');
    $leave = LeaveRequest::create(['user_id' => $admin->id, 'type' => 'cuti', 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'reason' => 'x']);
    $other = LeaveRequest::create(['user_id' => $this->employee->id, 'type' => 'cuti', 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'reason' => 'x']);
    ($this->loginAs)($admin);

    livewire(LeaveApprovals::class)->assertTableActionHidden('approve', $leave)->assertTableActionVisible('approve', $other);
});

it('lets only the superadmin turn features off for everyone', function () {
    ($this->loginAs)($this->employee);
    $this->get("{$this->base}/pengaturan")->assertForbidden();
    $this->get("{$this->base}/hari-libur")->assertForbidden();
    $this->get("{$this->base}/reimburse")->assertOk();

    ($this->loginAs)($this->testUser);
    livewire(EmployeeSettings::class)
        ->assertFormSet(['features' => array_column(EmployeeFeature::cases(), 'value')])
        ->fillForm(['features' => ['izin']])->call('save')->assertHasNoFormErrors();
    livewire(EmployeeSettings::class)->assertFormSet(['features' => ['izin']]);

    foreach (['reimburse', 'tugas', 'bagi-tugas', 'kartu-identitas', 'surat-keterangan'] as $path) {
        $this->get("{$this->base}/{$path}")->assertForbidden();
    }

    ($this->loginAs)($this->employee);
    $this->get("{$this->base}/reimburse")->assertForbidden();
    $this->get($this->base)->assertOk()->assertDontSee('karyawan/reimburse')->assertDontSee('karyawan/tugas')->assertDontSee('kartu-identitas')->assertSee('karyawan/izin');
});

it('saves the work rules and starts counting absence today', function () {
    livewire(EmployeeSettings::class)->fillForm(['out_time' => '17:00'])->call('save')->assertHasFormErrors(['in_time']);
    livewire(EmployeeSettings::class)->fillForm(['in_time' => '08:00', 'out_time' => '17:00', 'tolerance' => 15, 'work_days' => [1, 2, 3, 4, 5, 6], 'signer_name' => 'Budi', 'signer_title' => 'Direktur'])->call('save')->assertHasNoFormErrors();

    $setting = EmployeeSetting::current();
    expect($setting)->tolerance->toBe(15)->work_days->toBe([1, 2, 3, 4, 5, 6])->and($setting->counts_from->toDateString())->toBe('2026-03-02')->and($setting->isWorkDay(Carbon::parse('2026-03-07')))->toBeTrue();

    livewire(Holidays::class)->callTableAction('create', data: ['date' => '2026-03-19', 'name' => 'Nyepi'])->assertHasNoTableActionErrors();
    livewire(Holidays::class)->callTableAction('create', data: ['date' => '2026-03-19', 'name' => 'Dobel'])->assertHasTableActionErrors(['date']);
});

it('issues a certificate that keeps its content and stays private', function () {
    ($this->loginAs)($this->employee);
    livewire(WorkCertificates::class)->assertActionDisabled('issue')->assertSee('jabatan, tanggal mulai bekerja dan nama dan jabatan penanda tangan');

    EmployeeSetting::current()->fill(['signer_name' => 'Budi', 'signer_title' => 'Direktur'])->save();
    ($this->loginAs)($this->testUser);
    livewire(Users::class)->callTableAction('changeAccess', $this->employee, ['job_title' => 'Teknisi', 'employee_number' => 'K-07', 'start_date' => '2025-01-06'])->assertHasNoTableActionErrors();

    ($this->loginAs)($this->employee);
    livewire(WorkCertificates::class)->callAction('issue', ['purpose' => 'pengajuan KPR'])->assertHasNoActionErrors();
    $certificate = WorkCertificate::sole();
    expect($certificate->number)->toBe('001/SKK/RHOCI/III/2026');
    Employeeship::query()->where('user_id', $this->employee->id)->update(['job_title' => 'Manajer']);
    $this->get("/cetak/surat-keterangan/{$certificate->id}")->assertOk()->assertSee('Teknisi')->assertSee('6 Januari 2025')->assertSee('pengajuan KPR')->assertSee('Budi')->assertDontSee('Manajer');

    ($this->loginAs)(($this->add)('Lain'));
    $this->get("/cetak/surat-keterangan/{$certificate->id}")->assertForbidden();
});

it('keeps employee numbers and quotation numbers unique', function () {
    $other = ($this->add)('Lain');
    $set = fn (User $user) => livewire(Users::class)->callTableAction('changeAccess', $user, ['employee_number' => 'K-07']);
    $set($this->employee)->assertHasNoTableActionErrors();
    $set($this->employee)->assertHasNoTableActionErrors();
    $set($other)->assertHasTableActionErrors(['employee_number']);

    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);
    $quote = fn (string $number) => Estimate::create(['client_id' => $client->id, 'estimate_number' => $number, 'date' => today(), 'expiration_date' => today()->addWeek(), 'status' => 'draft', 'currency_code' => 'IDR']);
    $quote('001/SPH/RHOCI/III/2026');
    expect(fn () => $quote('001/SPH/RHOCI/III/2026'))->toThrow(QueryException::class);
});

it('refuses to delete an account that has attendance', function () {
    ($this->loginAs)($this->employee);
    clockIn();

    expect(fn () => app(DeletesUsers::class)->delete($this->employee->fresh()))->toThrow(ValidationException::class);
    expect(DB::table('attendances')->count())->toBe(1);
});

it('has a complete official calendar with matching dates', function () {
    foreach (Holiday::official() as $year => $types) {
        $dates = [...array_keys($types['nasional']), ...array_keys($types['cuti-bersama'])];

        expect($types['nasional'])->toHaveCount($year === 2026 ? 17 : 18)
            ->and($types['cuti-bersama'])->toHaveCount(8)
            ->and(array_unique($dates))->toHaveCount(count($dates))
            ->and(array_filter($dates, static fn (string $date) => Carbon::createFromFormat('Y-m-d', $date)->format('Y-m-d') !== $date || ! str_starts_with($date, "{$year}-")))->toBe([])
            // Cuti bersama selalu jatuh di hari kerja.
            ->and(array_filter(array_keys($types['cuti-bersama']), static fn (string $date) => Carbon::parse($date)->isWeekend()))->toBe([]);
    }
});

it('fills holidays from the official calendar without touching existing ones', function () {
    Holiday::create(['date' => '2027-01-01', 'name' => 'Libur awal tahun', 'type' => 'perusahaan']);

    livewire(Holidays::class)->mountTableAction('official')
        ->setTableActionData(['year' => 2027])
        ->assertDontSee('Tahun Baru 2027 Masehi')->assertSee('Jumat, 5 Februari: Tahun Baru Imlek 2578 Kongzili')
        ->set('mountedTableActionsData.0.cuti-bersama', ['2027-02-05'])
        ->callMountedTableAction()->assertHasNoTableActionErrors()->assertNotified('18 tanggal ditambahkan')->assertSee('Isra Mikraj');

    expect(Holiday::whereYear('date', 2027)->count())->toBe(19)
        ->and(Holiday::whereDate('date', '2027-01-01')->sole()->name)->toBe('Libur awal tahun')
        ->and(Holiday::where('type', 'cuti-bersama')->sole()->label())->toBe('Cuti bersama Tahun Baru Imlek 2578 Kongzili');

    ($this->loginAs)($this->employee);
    $this->get("{$this->base}/hari-libur")->assertForbidden();
});

it('shows red dates to employees and does not count them as absent', function () {
    schedule();
    Holiday::create(['date' => '2026-03-03', 'name' => 'Ulang tahun kantor', 'type' => 'cuti-bersama']);
    ($this->at)('2026-03-05 09:00');
    Employeeship::query()->where('user_id', $this->employee->id)->update(['created_at' => '2026-03-01']);
    ($this->loginAs)($this->employee);

    $page = livewire(AttendanceHistory::class)->assertSee('Selasa, 3 Maret')->assertSee('Cuti bersama Ulang tahun kantor');
    expect($page->viewData('totals')['alpa'])->toBe(2);
    $page->call('nextMonth')->assertSee('April 2026');
});

it('lets only the owner record leave for an employee', function () {
    $admin = ($this->add)('Admin', 'admin');
    $data = ['user_id' => $this->employee->id, 'type' => 'cuti', 'start_date' => '2026-03-04', 'end_date' => '2026-03-05', 'reason' => 'Cuti tahunan'];

    livewire(LeaveApprovals::class)->callAction('record', $data)->assertHasNoActionErrors();
    expect(LeaveRequest::sole())->status->toBe(LeaveStatus::Approved)->user_id->toBe($this->employee->id)->decided_by->toBe($this->testUser->id)
        ->and($this->employee->notifications()->count())->toBe(1);
    livewire(LeaveApprovals::class)->callAction('record', $data)->assertHasActionErrors(['start_date']);

    ($this->loginAs)($admin);
    livewire(LeaveApprovals::class)->assertActionHidden('record');
});
