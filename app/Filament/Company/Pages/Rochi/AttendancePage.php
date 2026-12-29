<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Concerns\ClocksAttendance;
use App\Enums\Rochi\MemberType;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\EmployeeSetting;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttendanceTable;
use App\Services\Rochi\TaskService;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class AttendancePage extends EmployeePage
{
    use ClocksAttendance;

    protected static ?string $slug = 'karyawan/absen';

    protected static ?string $title = 'Absen';

    protected static ?string $navigationLabel = 'Absen';

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static string $view = 'filament.company.rochi.attendance';

    public function journalAction(): Action
    {
        $attendance = fn () => app(AttendanceService::class)->current(auth()->user());

        return Action::make('journal')
            ->label(fn () => filled($attendance()?->activity) ? 'Ubah jurnal' : 'Isi jurnal hari ini')
            ->color('gray')
            ->size('xl')
            ->visible(fn () => $attendance()?->member_type === MemberType::Intern)
            ->modalHeading('Jurnal hari ini')
            ->modalSubmitActionLabel('Simpan jurnal')
            ->fillForm(function () use ($attendance) {
                $journal = $attendance()?->only(['activity', 'learning', 'obstacle']) ?? [];

                return [...$journal, 'activity' => ($journal['activity'] ?? null) ?: app(TaskService::class)->journalDraft(auth()->user())];
            })
            ->form(AttendanceTable::journalFields())
            ->action(function (array $data) use ($attendance) {
                $attendance()?->update($data);

                Notification::make()->success()->title('Jurnal tersimpan')->send();
            });
    }

    public function getHeading(): string
    {
        return '';
    }

    /**
     * Hari kerja dari Senin sampai hari ini.
     *
     * @return array<array{name: string, time: ?string, isToday: bool}>
     */
    private function week(string $timezone): array
    {
        $today = company_today();
        $start = $today->copy()->startOfWeek(CarbonInterface::MONDAY);
        $records = Attendance::query()
            ->whereBelongsTo(auth()->user())
            ->whereBetween('date', [$start->toDateString(), $today->toDateString()])
            ->get()
            ->keyBy(static fn (Attendance $record) => $record->date->toDateString());

        return array_map(static function (int $index) use ($start, $today, $records, $timezone) {
            $date = $start->copy()->addDays($index);
            $record = $records->get($date->toDateString());

            return [
                'name' => $date->locale('id')->translatedFormat('l, j M'),
                'time' => $record ? $record->in_at->timezone($timezone)->format('H:i') . ($record->out_at ? ' sampai ' . $record->out_at->timezone($timezone)->format('H:i') : ', belum absen pulang') : null,
                'isToday' => $date->isSameDay($today),
            ];
        }, range(0, (int) $start->diffInDays($today)));
    }

    protected function getViewData(): array
    {
        $attendance = app(AttendanceService::class)->current(auth()->user());
        $timezone = CompanySettingsService::getDefaultTimezone();
        $type = $attendance?->member_type ?? AttendanceService::typeOf(auth()->user());

        return [
            'next' => $this->nextClock(),
            'inAt' => $attendance?->in_at->timezone($timezone)->format('H:i'),
            'outAt' => $attendance?->out_at?->timezone($timezone)->format('H:i'),
            'now' => company_now(),
            'hours' => array_filter([EmployeeSetting::current()->inTimeFor($type), EmployeeSetting::current()->outTimeFor($type)]),
            'places' => $this->clockPlaces(),
            'day' => app(AttendanceService::class)->day(auth()->user()),
            'week' => $this->week($timezone),
            'type' => $type,
            'journal' => filled($attendance?->activity) ? [
                'Uraian aktivitas' => $attendance->activity,
                'Pembelajaran yang diperoleh' => $attendance->learning,
                'Kendala yang dialami' => $attendance->obstacle,
            ] : [],
        ];
    }
}
