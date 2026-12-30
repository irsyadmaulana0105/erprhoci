<?php

use App\Enums\Rochi\DayStatus;
use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\LeaveType;
use App\Filament\Company\Pages\Rochi\AttendanceHistory;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\LeaveApprovals;
use App\Filament\Company\Pages\Rochi\LeaveRequests;
use App\Filament\Company\Pages\Rochi\MonthlyRecap;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\Project;
use App\Models\Rochi\WorkPlace;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AttendanceCalendar;
use App\Services\Rochi\LeaveService;
use App\Services\Rochi\TeamService;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    $this->at = fn (string $time) => Carbon::setTestNow(Carbon::parse($time, 'Asia/Jakarta')->utc());
    // 2 Maret 2026 hari Senin.
    ($this->at)('2026-03-02 07:50');
    $add = fn (string $name, string $role = 'editor', string $type = 'karyawan') => app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), [
        'name' => $name, 'email' => strtolower($name) . '@example.com', 'password' => 'rahasia-123', 'role' => $role, 'apps' => ['absensi'], 'member_type' => $type,
    ]);
    $this->employee = $add('Sari');
    $this->admin = $add('Budi', 'admin');
    $this->intern = $add('Rina', 'editor', 'magang');
    $this->loginAs = function (User $user) {
        session()->forget('password_hash_web');
        $this->actingAs($user->fresh());
    };
    EmployeeSetting::current()->fill(['in_time' => '08:00', 'out_time' => '17:00', 'tolerance' => 10, 'counts_from' => '2026-03-02'])->save();
    WorkPlace::create(['name' => 'Kantor', 'latitude' => -7.4, 'longitude' => 112.7, 'radius' => 100]);
    $this->trip = fn (array $data = [], ?User $user = null) => LeaveRequest::create(['user_id' => ($user ?? $this->employee)->id, 'type' => LeaveType::FieldTrip, 'status' => LeaveStatus::Approved, 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'destination' => 'PT Maju, Gresik', 'reason' => 'Survei', ...$data]);
    $this->status = fn (User $user, string $date = '2026-03-02') => app(AttendanceCalendar::class)->month($this->testCompany->fresh(), collect([$user->fresh()]), Carbon::parse('2026-03-01', 'Asia/Jakarta'))[$user->id][$date];
});

afterEach(function () {
    Carbon::setTestNow();
    CompanySettingsService::invalidateSettings($this->testCompany->id);
});

function clockAt(string $side, bool $inOffice = false, int $accuracy = 20): void
{
    livewire(EmployeeHome::class)->call('clock', $side, $inOffice ? -7.4 : -7.16, 112.7, $accuracy);
}

it('takes a planned trip from request to an attendance outside the office', function () {
    ($this->loginAs)($this->employee);
    livewire(LeaveRequests::class)
        ->callAction('submit', ['type' => 'dinas', 'start_date' => '2026-03-03', 'end_date' => '2026-03-04', 'destination' => '', 'reason' => 'Pasang panel'])
        ->assertHasActionErrors(['destination' => 'required'])
        ->setActionData(['destination' => 'PT Maju, Gresik'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $trip = LeaveRequest::sole();
    expect($trip->isPending())->toBeTrue()->and($trip->tripDetail())->toBe('Tujuan: PT Maju, Gresik');

    ($this->loginAs)($this->testUser);
    livewire(LeaveApprovals::class)->assertSee('PT Maju, Gresik')->callTableAction('approve', $trip)->assertHasNoTableActionErrors();

    ($this->loginAs)($this->employee);
    clockAt('in');
    expect(Attendance::count())->toBe(0);

    ($this->at)('2026-03-03 07:55');
    livewire(EmployeeHome::class)->assertSee('Dinas luar, PT Maju, Gresik.')->assertSee('Sudah disetujui.')->assertDontSee('Absen hanya bisa di')->assertActionHidden('trip');
    clockAt('in');
    ($this->at)('2026-03-03 17:05');
    clockAt('out');

    $record = Attendance::sole();
    expect($record->in_place)->toBe('Dinas luar, PT Maju, Gresik')
        ->and($record->out_place)->toBe('Dinas luar, PT Maju, Gresik')
        ->and($record->mapUrl('in'))->not->toBeNull()
        ->and(($this->status)($this->employee, '2026-03-03'))->toMatchArray(['status' => DayStatus::Present, 'isTrip' => true]);

    livewire(AttendanceHistory::class)->assertSeeHtml('<em>dinas</em>');
    ($this->loginAs)($this->testUser);
    livewire(MonthlyRecap::class)->assertSee('Dinas luar');
    livewire(EmployeeAttendance::class)->assertSee('PT Maju, Gresik');
});

it('lets a sudden trip clock in at once and drops the day when it is rejected', function () {
    ($this->loginAs)($this->employee);
    livewire(EmployeeHome::class)
        ->assertActionVisible('trip')
        ->callAction('trip', ['destination' => 'Gudang klien', 'reason' => 'Panel mati'])
        ->assertHasNoActionErrors()
        ->assertSee('Menunggu persetujuan.')
        ->assertActionHidden('trip');
    clockAt('in');

    $trip = LeaveRequest::sole();
    expect(Attendance::sole()->leave_request_id)->toBe($trip->id)
        ->and(($this->status)($this->employee)['status'])->toBe(DayStatus::Present);
    livewire(LeaveRequests::class)->assertTableActionHidden('cancel', $trip->id);
    expect(fn () => app(LeaveService::class)->cancel($this->employee, $trip))->toThrow(HttpException::class);

    ($this->loginAs)($this->testUser);
    livewire(LeaveApprovals::class)->callTableAction('reject', $trip, ['note' => 'Tidak ada tugas']);

    expect(Attendance::query()->counted()->count())->toBe(0);
    ($this->at)('2026-03-03 07:50');
    $day = ($this->status)($this->employee);
    expect($day['status'])->toBe(DayStatus::Absent)->and($day['note'])->toContain('ditolak');
    ($this->loginAs)($this->employee);
    livewire(AttendanceHistory::class)->assertSee('Dinas luar ditolak, tidak dihitung hadir');

    // Keputusan yang diganti mengembalikan harinya.
    ($this->loginAs)($this->testUser);
    livewire(LeaveApprovals::class)->filterTable('status', 'ditolak')->callTableAction('approve', $trip);
    expect(($this->status)($this->employee)['status'])->toBe(DayStatus::Present);
});

it('counts a refused day again once the superadmin corrects it', function () {
    $trip = ($this->trip)();
    ($this->loginAs)($this->employee);
    clockAt('in');
    $trip->update(['status' => LeaveStatus::Rejected]);

    ($this->loginAs)($this->testUser);
    livewire(EmployeeAttendance::class)
        ->callTableAction('correct', Attendance::sole(), ['in_at' => '2026-03-02 07:30:00', 'out_at' => null, 'reason' => 'Ternyata di kantor'])
        ->assertHasNoTableActionErrors();

    expect(Attendance::sole()->leave_request_id)->toBeNull()->and(Attendance::query()->counted()->count())->toBe(1);
});

it('refuses an attendance outside without a trip, or with a point too rough', function () {
    ($this->loginAs)($this->employee);
    livewire(EmployeeHome::class)->call('clock', 'in', -7.16, 112.7, 20)->assertNotified('Absen belum tercatat');
    ($this->trip)([], $this->intern);
    clockAt('in');
    expect(Attendance::count())->toBe(0);

    ($this->trip)();
    clockAt('in', accuracy: 5000);
    expect(Attendance::count())->toBe(0);
    clockAt('in', accuracy: 600);
    expect(Attendance::count())->toBe(1);
});

it('records an attendance in the office as an ordinary one during a trip', function () {
    ($this->trip)();
    ($this->loginAs)($this->employee);
    clockAt('in', inOffice: true);
    clockAt('out');

    expect(Attendance::sole())->leave_request_id->toBeNull()->in_place->toBe('Kantor')->out_place->toBe('Dinas luar, PT Maju, Gresik');
});

it('counts late from the start time of the trip', function (?string $start, int $late) {
    ($this->trip)(['start_time' => $start]);
    ($this->at)('2026-03-02 10:20');
    ($this->loginAs)($this->employee);
    clockAt('in');

    expect(Attendance::sole()->late_minutes)->toBe($late);
})->with(['jam kantor' => [null, 140], 'jam sepuluh' => ['10:00', 20], 'jam sebelas' => ['11:00', 0]]);

it('lets the superadmin assign a trip, interns included', function () {
    livewire(LeaveApprovals::class)
        ->callAction('record', ['user_id' => $this->intern->id, 'type' => 'dinas', 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'destination' => 'Pameran', 'start_time' => '07:30', 'reason' => 'Jaga stan'])
        ->assertHasNoActionErrors();

    expect(LeaveRequest::sole())->status->toBe(LeaveStatus::Approved)->destination->toBe('Pameran')
        ->and($this->intern->notifications()->count())->toBe(1);

    ($this->loginAs)($this->intern);
    clockAt('in');
    expect(Attendance::sole()->leave_request_id)->not->toBeNull();
});

it('does not let an administrator approve their own trip', function () {
    $own = ($this->trip)(['status' => LeaveStatus::Pending], $this->admin);
    $other = ($this->trip)(['status' => LeaveStatus::Pending]);

    ($this->loginAs)($this->admin);
    livewire(LeaveApprovals::class)->assertTableActionHidden('approve', $own)->callTableAction('approve', $other);

    expect($own->fresh()->isPending())->toBeTrue()->and($other->fresh()->status)->toBe(LeaveStatus::Approved);
});

it('allows sick leave during a trip but not two trips on one day or a trip in the past', function () {
    ($this->trip)();
    ($this->loginAs)($this->employee);
    $page = livewire(LeaveRequests::class);
    $data = ['start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'destination' => 'Gresik', 'reason' => 'Demam'];

    $page->callAction('submit', [...$data, 'type' => 'dinas'])->assertHasActionErrors(['start_date']);
    livewire(LeaveRequests::class)->callAction('submit', [...$data, 'type' => 'dinas', 'start_date' => '2026-02-27', 'end_date' => '2026-02-27'])->assertHasActionErrors(['start_date']);
    livewire(LeaveRequests::class)->callAction('submit', [...$data, 'type' => 'sakit'])->assertHasNoActionErrors();

    expect(LeaveRequest::where('type', LeaveType::Sick)->sole()->destination)->toBeNull();
});

it('offers only the projects where the employee has a task', function () {
    $project = fn (string $name) => Project::create(['name' => $name, 'status' => 'active', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);
    $mine = $project('Gudang');
    $secret = $project('Rahasia');
    $mine->tasks()->create(['name' => 'Pasang', 'assigned_to' => $this->employee->id, 'start_date' => '2026-03-01', 'end_date' => '2026-03-05']);

    ($this->loginAs)($this->employee);
    $data = ['destination' => 'Gresik', 'reason' => 'Pasang'];
    livewire(EmployeeHome::class)->mountAction('trip')->assertDontSee('Rahasia');
    livewire(EmployeeHome::class)->callAction('trip', [...$data, 'project_id' => $secret->id])->assertHasActionErrors(['project_id']);
    livewire(EmployeeHome::class)->callAction('trip', [...$data, 'project_id' => $mine->id])->assertHasNoActionErrors();

    expect(LeaveRequest::sole()->tripDetail())->toContain('Proyek: Gudang');
});

it('hides the trip button when the superadmin turns the feature off', function () {
    EmployeeSetting::current()->fill(['disabled_features' => [EmployeeFeature::Leave->value]])->save();
    ($this->loginAs)($this->employee);

    livewire(EmployeeHome::class)->assertActionHidden('trip')->assertDontSee('Dinas luar hari ini');
});
