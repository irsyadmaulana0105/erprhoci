<?php

use App\Filament\Company\Pages\Rochi\AttendancePage;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\WorkPlaces;
use App\Models\Company;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\WorkPlace;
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

    livewire(AttendancePage::class)->assertSee('Absen hanya bisa di Kantor utama atau Workshop')->call('clock', 'in', -7.4480, 112.7184, 12);
    livewire(AttendancePage::class)->call('clock', 'out', -7.4601, 112.7183, 12);

    expect(Attendance::sole())->in_place->toBe('Kantor utama')->out_place->toBe('Workshop');
    livewire(EmployeeAttendance::class)->assertSee('Kantor utama')->assertSee('Workshop');
});

it('refuses attendance outside the office, in and out', function () {
    addOffice();

    livewire(AttendancePage::class)->call('clock', 'in', -7.4568, 112.7183, 10)->assertNotified();
    expect(Attendance::count())->toBe(0);

    livewire(AttendancePage::class)->call('clock', 'in', -7.4478, 112.7183, 10);
    livewire(AttendancePage::class)->call('clock', 'out', -6.2, 106.8, 10);
    expect(Attendance::sole()->out_at)->toBeNull();
});

it('allows for GPS error near the edge but not for a rough position', function (float $latitude, int $accuracy, int $saved) {
    addOffice(['latitude' => 0, 'longitude' => 0]);

    livewire(AttendancePage::class)->call('clock', 'in', $latitude, 0, $accuracy);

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

    livewire(AttendancePage::class)->assertDontSee('Absen hanya bisa di')->call('clock', 'in', 0, 0, 5000);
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
