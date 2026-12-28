<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Models\Employeeship;
use App\Models\Rochi\EmployeeSetting;
use App\Services\Rochi\AttendanceCalendar;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class MonthlyRecap extends EmployeePage
{
    protected static ?string $slug = 'karyawan/rekap-bulanan';

    protected static ?string $title = 'Rekap bulanan';

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static string $view = 'filament.company.rochi.monthly-recap';

    #[Locked]
    public string $month = '';

    public static function canAccess(): bool
    {
        return EmployeeAttendance::canAccess();
    }

    public function mount(): void
    {
        $this->month = company_today()->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->month = $this->firstDay()->subMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = min($this->firstDay()->addMonth()->format('Y-m'), company_today()->format('Y-m'));
    }

    protected function getViewData(): array
    {
        $company = Filament::getTenant();
        $calendar = app(AttendanceCalendar::class);
        $members = Employeeship::query()
            ->with('user')
            ->whereBelongsTo($company)
            ->whereJsonContains('apps', PortalApp::Attendance->value)
            ->get()
            ->filter(static fn (Employeeship $member) => $member->user !== null)
            ->sortBy('user.name');
        $months = $calendar->month($company, $members->pluck('user'), $this->firstDay());

        return [
            'company' => $company,
            'monthName' => $this->firstDay()->locale('id')->translatedFormat('F Y'),
            'hasNext' => $this->month < company_today()->format('Y-m'),
            'hasSchedule' => EmployeeSetting::current()->hasSchedule(),
            'rows' => $members->map(static fn (Employeeship $member) => [
                'name' => $member->user->name,
                'type' => $member->member_type->getLabel(),
                ...$calendar->summary($months[$member->user_id]),
            ])->values(),
        ];
    }

    private function firstDay(): Carbon
    {
        return Carbon::parse("{$this->month}-01");
    }
}
