<?php

use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\ProjectStatus;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\EmployeeSettings;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\WorkPlaces;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\Project;
use App\Models\Rochi\WorkPlace;
use App\Models\User;
use App\Services\Rochi\TeamAttendance;
use App\Services\Rochi\TeamService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

function addOffice(array $attributes = []): WorkPlace
{
    return WorkPlace::create(['name' => 'Kantor utama', 'latitude' => -7.4478, 'longitude' => 112.7183, 'radius' => 100, ...$attributes]);
}

it('measures the distance in meters', function () {
    $office = new WorkPlace(['latitude' => 0, 'longitude' => 0]);

    expect($office->distanceTo(0, 0))->toBe(0)->and($office->distanceTo(1, 0))->toBe(111_195)->and($office->distanceTo(0, 0.001))->toBe(111);
});

it('accepts attendance at the office and names the place in the recap', function () {
    addOffice();
    addOffice(['name' => 'Workshop', 'latitude' => -7.46]);

    livewire(EmployeeHome::class)->call('clock', 'in', -7.4480, 112.7184, 12);
    livewire(EmployeeHome::class)->call('clock', 'out', -7.4601, 112.7183, 12);

    expect(Attendance::sole())->in_place->toBe('Kantor utama')->out_place->toBe('Workshop');
    livewire(EmployeeAttendance::class)->assertSee('Kantor utama')->assertSee('Workshop');
});

it('refuses attendance outside the office, in and out', function () {
    addOffice();

    livewire(EmployeeHome::class)->call('clock', 'in', -7.4568, 112.7183, 10)->assertNotified();
    expect(Attendance::count())->toBe(0);

    livewire(EmployeeHome::class)->call('clock', 'in', -7.4478, 112.7183, 10);
    livewire(EmployeeHome::class)->call('clock', 'out', -6.2, 106.8, 10);
    expect(Attendance::sole()->out_at)->toBeNull();
});

it('allows for GPS error near the edge but not for a rough position', function (float $latitude, int $accuracy, int $saved) {
    addOffice(['latitude' => 0, 'longitude' => 0]);

    livewire(EmployeeHome::class)->call('clock', 'in', $latitude, 0, $accuracy);

    expect(Attendance::count())->toBe($saved);
})->with([
    '122 m, akurasi 30' => [0.0011, 30, 1],
    '122 m, akurasi 10' => [0.0011, 10, 0],
    '178 m, akurasi 140' => [0.0016, 140, 0],
    'tepat di titik, akurasi 5 km' => [0.0, 5000, 0],
]);

it('ignores places of another company', function () {
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    DB::table('work_places')->insert(['company_id' => $other->id, 'name' => 'Lain', 'latitude' => 10, 'longitude' => 10, 'radius' => 100]);

    livewire(EmployeeHome::class)->assertDontSee('Absen hanya bisa di')->call('clock', 'in', 0, 0, 5000);
    expect(Attendance::count())->toBe(1);
    livewire(WorkPlaces::class)->assertCanNotSeeTableRecords(DB::table('work_places')->get()->map(fn ($row) => (new WorkPlace)->forceFill((array) $row)));
});

it('lets the superadmin manage the places', function () {
    livewire(WorkPlaces::class)
        ->assertSee('masih diterima dari mana saja')
        ->mountTableAction('create')->assertSee('Pakai lokasi saya sekarang')
        ->setTableActionData(['name' => 'Kantor', 'latitude' => -7.44, 'longitude' => 112.7, 'radius' => 10])->callMountedTableAction()
        ->assertHasTableActionErrors(['radius'])
        ->setTableActionData(['radius' => 80])->callMountedTableAction()
        ->assertHasNoTableActionErrors()
        ->assertSee('hanya bisa absen masuk dan pulang di lokasi ini');

    $place = WorkPlace::sole();
    expect($place)->company_id->toBe($this->testCompany->id)->radius->toBe(80);

    livewire(WorkPlaces::class)->callTableAction('edit', $place, ['radius' => 150])->callTableAction('delete', $place);
    expect(WorkPlace::count())->toBe(0);
});

it('keeps the places away from other members', function () {
    $this->actingAs(memberWith(['absensi'], 'admin'));

    $this->get("/company/{$this->testCompany->id}/karyawan/lokasi-absen")->assertForbidden();
    $this->get("/company/{$this->testCompany->id}/karyawan")->assertOk()->assertDontSee('lokasi-absen');
});

it('shows the superadmin the attendance rules instead of the clock button', function () {
    addOffice();
    $url = "/company/{$this->testCompany->id}";

    $this->get("{$url}/karyawan")->assertOk()->assertSee('Aturan absen')->assertSee('Belum diatur')->assertSee('Kantor utama')->assertSee('Atur jam absen')
        ->assertDontSee('Absen masuk')->assertDontSee('Riwayat absen')->assertDontSee("{$url}/karyawan/absen\"", false);
    $this->get("{$url}/portal")->assertOk()->assertSee('Atur jam absen')->assertSee('orang absen masuk')->assertDontSee('Absen masuk');

    livewire(EmployeeSettings::class)->fillForm(['in_time' => '08:00', 'out_time' => '17:00', 'intern_in_time' => '09:00', 'tolerance' => 10])->call('save')->assertHasNoFormErrors();
    livewire(EmployeeHome::class)->assertSee('08:00 - 17:00')->assertSee('09:00 - 17:00')->assertSee('10 menit')->assertSee('Sen, Sel, Rab, Kam, Jum');

});

it('keeps one clock button for everyone else, admins included', function () {
    $url = "/company/{$this->testCompany->id}";

    $this->actingAs(memberWith(['absensi'], 'admin'));
    $this->get("{$url}/karyawan")->assertOk()->assertSee('Absen masuk')->assertSee('Riwayat absen')->assertDontSee('Atur jam absen');
    $this->get("{$url}/portal")->assertOk()->assertDontSee('Absen masuk')->assertSeeHtml('id="app-karyawan"')->assertDontSee('Atur jam absen');
});

it('draws the project schedule and the last seven days of team attendance for the superadmin only', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-02 12:00', 'UTC'));
    livewire(Overview::class)->assertSee('Belum ada proyek yang direncanakan atau berjalan')->assertSee('Belum ada karyawan yang diberi akses');

    $project = Project::create(['name' => 'Panel conveyor', 'number' => 'PRJ-1', 'start_date' => '2026-02-20', 'end_date' => '2026-03-20', 'status' => ProjectStatus::Active]);
    [$first, $second] = [memberWith(['absensi']), memberWith(['proyek', 'absensi'], email: 'kedua@example.com')];
    memberWith(['dokumen'], email: 'tanpa-absen@example.com');
    EmployeeSetting::current()->fill(['in_time' => '08:00', 'counts_from' => '2026-02-01'])->save();
    Employeeship::query()->update(['created_at' => '2026-01-01']);
    $clock = fn (User $user, string $date, int $late = 0) => Attendance::create(['user_id' => $user->id, 'date' => $date, 'in_at' => Carbon::parse("{$date} 08:00", 'Asia/Jakarta')->utc(), 'late_minutes' => $late, 'in_latitude' => 0, 'in_longitude' => 0, 'in_accuracy' => 5]);
    $clock($first, '2026-02-27');
    $clock($second, '2026-02-27', 20);
    $clock($first, '2026-02-26');
    $clock($first, '2026-03-02');

    $week = app(TeamAttendance::class)->week($this->testCompany->fresh());
    $counts = fn (int $day) => array_intersect_key($week['days'][$day], array_flip(['hadir', 'terlambat', 'izin', 'alpa', 'belum']));

    expect($week)->total->toBe(2)->present->toBe(1)->days->toHaveCount(7)
        ->and($counts(2))->toBe(['hadir' => 1, 'terlambat' => 0, 'izin' => 0, 'alpa' => 1, 'belum' => 0])
        ->and($counts(3))->toBe(['hadir' => 1, 'terlambat' => 1, 'izin' => 0, 'alpa' => 0, 'belum' => 0])
        ->and($week['days'][4]['isOff'])->toBeTrue()
        ->and($counts(6))->toBe(['hadir' => 1, 'terlambat' => 0, 'izin' => 0, 'alpa' => 0, 'belum' => 1]);

    livewire(Overview::class)->assertSee('Jadwal proyek')->assertSee($project->name)->assertSee('dari 2 orang sudah absen hari ini');
});

it('leaves the schedule and team attendance off the dashboard of members', function () {
    $this->actingAs(memberWith(['proyek', 'absensi'], 'admin'));
    livewire(Overview::class)->assertDontSee('Jadwal proyek')->assertDontSee('Kehadiran tim')->assertSee('Progres proyek');
});

it('clocks in and out from the employee home, with the location check', function () {
    $this->actingAs(memberWith(['absensi']));
    WorkPlace::create(['name' => 'Kantor', 'latitude' => -7.4478, 'longitude' => 112.7183, 'radius' => 100]);
    WorkPlace::create(['name' => 'Workshop', 'latitude' => -7.46, 'longitude' => 112.7183, 'radius' => 100]);

    livewire(EmployeeHome::class)->assertSee('Absen hanya bisa di Kantor atau Workshop')->call('clock', 'in', -6.2, 106.8, 10)->assertNotified('Absen belum tercatat');
    expect(Attendance::count())->toBe(0);

    livewire(EmployeeHome::class)->call('clock', 'in', -7.4478, 112.7183, 10)->assertSee('belum pulang')->assertSee('Ya, absen pulang');
    livewire(EmployeeHome::class)->call('clock', 'out', -7.4478, 112.7183, 10)->assertDontSee('Ya, absen pulang');
    expect(Attendance::sole()->out_at)->not->toBeNull();
});

it('refuses clocking once access to attendance is taken away', function () {
    $user = memberWith(['absensi']);
    $this->actingAs($user);
    $page = livewire(EmployeeHome::class);

    app(TeamService::class)->changeAccess($this->testCompany, $user, 'editor', ['dokumen'], MemberType::Employee);
    $page->call('clock', 'in', -7.4478, 112.7183, 10)->assertForbidden();
    expect(Attendance::count())->toBe(0);
});
