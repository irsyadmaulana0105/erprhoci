<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttendanceTable;
use App\Services\Rochi\TaskService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Validator;

class AttendancePage extends EmployeePage
{
    protected static ?string $slug = 'karyawan/absen';

    protected static ?string $title = 'Absen';

    protected static ?string $navigationLabel = 'Absen';

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static string $view = 'filament.company.rochi.attendance';

    public function clock(AttendanceService $service, string $side, mixed $latitude, mixed $longitude, mixed $accuracy): void
    {
        $place = Validator::make(compact('side', 'latitude', 'longitude', 'accuracy'), [
            'side' => ['required', 'in:in,out'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'between:0,10000000'],
        ])->validate();

        $arguments = [auth()->user(), (float) $place['latitude'], (float) $place['longitude'], (int) round($place['accuracy'])];
        $saved = $side === 'in' ? $service->clockIn(...$arguments) : $service->clockOut(...$arguments);
        $word = $side === 'in' ? 'masuk' : 'pulang';

        $saved
            ? Notification::make()->success()->title("Absen {$word} tercatat pukul " . company_now()->format('H:i'))->send()
            : Notification::make()->warning()->title("Absen {$word} hari ini sudah tercatat sebelumnya")->send();
    }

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

    protected function getViewData(): array
    {
        $attendance = app(AttendanceService::class)->current(auth()->user());
        $timezone = CompanySettingsService::getDefaultTimezone();

        return [
            'next' => match (true) {
                $attendance === null => 'in',
                $attendance->out_at === null => 'out',
                default => null,
            },
            'inAt' => $attendance?->in_at->timezone($timezone)->format('H:i'),
            'outAt' => $attendance?->out_at?->timezone($timezone)->format('H:i'),
            'now' => company_now(),
            'type' => $attendance?->member_type ?? AttendanceService::typeOf(auth()->user()),
            'journal' => filled($attendance?->activity) ? [
                'Uraian aktivitas' => $attendance->activity,
                'Pembelajaran yang diperoleh' => $attendance->learning,
                'Kendala yang dialami' => $attendance->obstacle,
            ] : [],
        ];
    }
}
