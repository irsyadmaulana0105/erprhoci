<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Models\Rochi\Attendance;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttendanceService;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class AttendancePage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'absensi';

    protected static ?string $title = 'Absensi';

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static string $view = 'filament.company.rochi.attendance';

    public static function canAccess(): bool
    {
        return AppAccess::allows(PortalApp::Attendance);
    }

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

    public function table(Table $table): Table
    {
        $company = Filament::getTenant();
        $seesEveryone = auth()->user()->hasCompanyRole($company, 'admin');
        $timezone = CompanySettingsService::getDefaultTimezone();

        $time = static fn (string $side, string $label) => Tables\Columns\TextColumn::make("{$side}_at")
            ->label($label)
            ->dateTime('H:i', $timezone)
            ->description(static fn (Attendance $record) => $record->{"{$side}_at"} ? "Lihat lokasi (± {$record->{"{$side}_accuracy"}} m)" : null)
            ->url(static fn (Attendance $record) => $record->mapUrl($side), shouldOpenInNewTab: true);

        return $table
            ->heading($seesEveryone ? 'Rekap semua orang' : 'Riwayat saya')
            ->query(static fn () => Attendance::query()->with('user')->when(! $seesEveryone, static fn (Builder $query) => $query->whereBelongsTo(auth()->user())))
            ->defaultSort('in_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('Nama')->searchable($seesEveryone)->weight('medium')->visible($seesEveryone),
                $time('in', 'Masuk'),
                $time('out', 'Pulang')->placeholder('Belum absen'),
                Tables\Columns\TextColumn::make('duration')->label('Lama')->state(static fn (Attendance $record) => $record->duration()),
            ])
            ->filters([
                Tables\Filters\Filter::make('period')
                    ->form([
                        DatePicker::make('from')->label('Dari')->default(static fn () => company_today()->startOfMonth()->toDateString()),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(static fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('date', '>=', $date))
                        ->when($data['until'] ?? null, static fn (Builder $query, string $date) => $query->whereDate('date', '<=', $date)))
                    ->indicateUsing(static fn (array $data) => array_filter([
                        'from' => ($data['from'] ?? null) ? 'Dari ' . date('d/m/Y', strtotime($data['from'])) : null,
                        'until' => ($data['until'] ?? null) ? 'Sampai ' . date('d/m/Y', strtotime($data['until'])) : null,
                    ])),
                Tables\Filters\SelectFilter::make('user_id')
                    ->label('Nama')
                    ->options(static fn () => $company->allUsers()->pluck('name', 'id'))
                    ->visible($seesEveryone),
            ])
            ->emptyStateHeading('Belum ada absen pada rentang ini')
            ->emptyStateDescription('Tekan Absen masuk di atas, atau ubah tanggal di Filter.');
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
        ];
    }
}
