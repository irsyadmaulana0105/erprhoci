<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\DayStatus;
use App\Enums\Rochi\MemberType;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\Holiday;
use App\Services\Rochi\AttendanceCalendar;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttendanceTable;
use Filament\Facades\Filament;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class AttendanceHistory extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/riwayat';

    protected static ?string $title = 'Riwayat absen';

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static string $view = 'filament.company.rochi.attendance-history';

    #[Locked]
    public string $month = '';

    #[Locked]
    public ?string $day = null;

    public function mount(): void
    {
        $this->month = company_today()->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->moveTo($this->firstDay()->subMonth());
    }

    public function nextMonth(): void
    {
        $next = $this->firstDay()->addMonth();

        // Bulan depan dibuka untuk melihat tanggal merah.
        if ($next->format('Y-m') <= self::lastMonth()) {
            $this->moveTo($next);
        }
    }

    /**
     * Menekan tanggal yang sama dua kali menampilkan lagi seluruh bulan.
     */
    public function showDay(int $number): void
    {
        abort_unless($number >= 1 && $number <= $this->firstDay()->daysInMonth, 404);

        $day = $this->firstDay()->setDay($number)->toDateString();
        $this->day = $this->day === $day ? null : $day;
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return AttendanceTable::configure($table, showsNames: false, showsJournal: AttendanceService::typeOf(auth()->user()) === MemberType::Intern)
            ->query(fn () => $this->records()->when($this->day, static fn (Builder $query, string $day) => $query->whereDate('date', $day)))
            ->filters([])
            ->heading(fn () => $this->day ? Carbon::parse($this->day)->locale('id')->translatedFormat('l, j F Y') : 'Sebulan penuh')
            ->emptyStateHeading(fn () => $this->day ? 'Tidak ada absen di tanggal ini' : 'Belum ada absen di bulan ini')
            ->emptyStateDescription(null);
    }

    protected function getViewData(): array
    {
        $first = $this->firstDay();
        $timezone = company_now()->timezone;
        $calendar = app(AttendanceCalendar::class);
        $user = auth()->user();
        $holidays = Holiday::query()->whereBetween('date', [$first->toDateString(), $first->copy()->endOfMonth()->toDateString()])->orderBy('date')->get();
        $redDates = $holidays->map(static fn (Holiday $holiday) => $holiday->date->toDateString())->all();
        $statuses = $calendar->month(Filament::getTenant(), collect([$user]), $first)[$user->id];

        return [
            'user' => $user,
            'holidays' => $holidays,
            'totals' => $calendar->summary($statuses),
            'hasSchedule' => EmployeeSetting::current()->hasSchedule(),
            'monthName' => $first->locale('id')->translatedFormat('F Y'),
            'hasNext' => $this->month < self::lastMonth(),
            // Minggu dimulai hari Senin.
            'blanks' => $first->dayOfWeekIso - 1,
            'days' => collect(range(1, $first->daysInMonth))->map(function (int $number) use ($first, $statuses, $timezone, $redDates) {
                $date = $first->copy()->setDay($number)->toDateString();
                ['record' => $record, 'status' => $status, 'isTrip' => $isTrip, 'note' => $note] = $statuses[$date];

                return [
                    'number' => $number,
                    'isRed' => in_array($date, $redDates, true) || Carbon::parse($date)->isSunday(),
                    'status' => $status,
                    'note' => implode(', ', array_filter([$isTrip ? $record->tripText() : null, $note])),
                    'mark' => match (true) {
                        $status === DayStatus::Late => 'telat',
                        $isTrip => 'dinas',
                        default => null,
                    },
                    'name' => Carbon::parse($date)->locale('id')->translatedFormat('l, j F'),
                    'in' => $record?->in_at->timezone($timezone)->format('H:i'),
                    'out' => $record?->out_at?->timezone($timezone)->format('H:i'),
                    'isToday' => $date === company_today()->toDateString(),
                    'isChosen' => $date === $this->day,
                ];
            }),
        ];
    }

    private static function lastMonth(): string
    {
        return company_today()->addYear()->format('Y') . '-12';
    }

    private function moveTo(Carbon $month): void
    {
        $this->month = $month->format('Y-m');
        $this->day = null;
        $this->resetTable();
    }

    private function firstDay(): Carbon
    {
        return Carbon::parse("{$this->month}-01");
    }

    private function records(): Builder
    {
        return Attendance::query()
            ->whereBelongsTo(auth()->user())
            ->whereBetween('date', [$this->firstDay()->toDateString(), $this->firstDay()->endOfMonth()->toDateString()]);
    }
}
