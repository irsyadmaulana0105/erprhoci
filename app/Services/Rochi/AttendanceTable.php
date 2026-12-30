<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\MemberType;
use App\Models\Rochi\Attendance;
use App\Services\CompanySettingsService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Tabel yang sama dipakai di riwayat pribadi dan di kedua rekap.
 */
class AttendanceTable
{
    public static function configure(Table $table, bool $showsNames, bool $showsJournal): Table
    {
        $timezone = CompanySettingsService::getDefaultTimezone();

        $time = static fn (string $side, string $label) => Tables\Columns\TextColumn::make("{$side}_at")
            ->label($label)
            ->dateTime('H:i', $timezone)
            ->description(static fn (Attendance $record) => match (true) {
                $record->{"{$side}_at"} === null => null,
                $record->{"{$side}_latitude"} === null => 'Diisi superadmin',
                default => $record->{"{$side}_place"} ?? "Lihat lokasi (± {$record->{"{$side}_accuracy"}} m)",
            })
            ->url(static fn (Attendance $record) => $record->mapUrl($side), shouldOpenInNewTab: true);

        return $table
            ->modifyQueryUsing(static fn (Builder $query) => $query->with('trip'))
            ->defaultSort('in_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('Nama')->searchable($showsNames)->weight('medium')->visible($showsNames),
                $time('in', 'Masuk'),
                $time('out', 'Pulang')->placeholder('Belum absen'),
                Tables\Columns\TextColumn::make('duration')->label('Lama')->state(static fn (Attendance $record) => $record->duration())->description(static fn (Attendance $record) => implode('. ', array_filter([$record->tripText(), $record->lateText(), $record->correction])) ?: null)->wrap(),
                Tables\Columns\TextColumn::make('activity')
                    ->label('Jurnal')
                    ->visible($showsJournal)
                    ->formatStateUsing(static fn (string $state) => $showsNames ? Str::limit($state, 60) : 'Sudah diisi')
                    ->wrap($showsNames)
                    ->placeholder('Belum diisi'),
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
            ])
            ->actions([
                Tables\Actions\Action::make('journal')
                    ->label(static fn (Attendance $record) => self::owns($record) ? 'Isi jurnal' : 'Lihat jurnal')
                    ->visible(static fn (Attendance $record) => $record->member_type === MemberType::Intern && (self::owns($record) || filled($record->activity)))
                    ->modalHeading(static fn (Attendance $record) => 'Jurnal ' . $record->date->locale('id')->translatedFormat('l, j F Y'))
                    ->fillForm(static fn (Attendance $record) => $record->only(['activity', 'learning', 'obstacle']))
                    ->form(self::journalFields())
                    ->disabledForm(static fn (Attendance $record) => ! self::owns($record))
                    ->modalSubmitAction(static fn (Attendance $record) => self::owns($record) ? null : false)
                    ->modalSubmitActionLabel('Simpan jurnal')
                    ->action(static function (Attendance $record, array $data) {
                        abort_unless(self::owns($record), 403);
                        $record->update($data);
                    }),
                Tables\Actions\Action::make('correct')
                    ->label('Koreksi jam')
                    ->visible(static fn (Attendance $record) => $showsNames && self::isSuperadmin($record))
                    ->modalHeading(static fn (Attendance $record) => "Koreksi absen {$record->user->name}")
                    ->modalDescription(static fn (Attendance $record) => $record->isRefused() ? 'Dinas luarnya ditolak. Kalau jamnya Anda koreksi, absen ini dihitung hadir sebagai absen kantor.' : null)
                    ->modalSubmitActionLabel('Simpan koreksi')
                    ->fillForm(static fn (Attendance $record) => $record->only(['in_at', 'out_at']))
                    ->form(self::timeFields('Misalnya lupa absen pulang'))
                    ->action(static function (Attendance $record, array $data) {
                        abort_unless(self::isSuperadmin($record), 403);
                        $trip = $record->isRefused() ? null : $record->trip;
                        $record->update([
                            'leave_request_id' => $trip?->id,
                            'in_at' => $data['in_at'],
                            'out_at' => $data['out_at'],
                            'late_minutes' => app(AttendanceCalendar::class)->lateMinutes($record->user, $record->member_type, Carbon::parse($data['in_at']), $record->date->toDateString(), $trip?->start_time),
                            'correction' => AttendanceService::correctionNote('Dikoreksi', auth()->user(), $data['reason']),
                        ]);
                    }),
            ])
            ->emptyStateHeading('Belum ada absen pada rentang ini')
            ->emptyStateDescription('Ubah tanggal di Filter untuk melihat bulan lain.');
    }

    /**
     * Urutan dan namanya mengikuti isian jurnal MagangHub.
     *
     * @return array<Textarea>
     */
    public static function journalFields(): array
    {
        $field = static fn (string $name, string $label, string $placeholder) => Textarea::make($name)
            ->label($label)
            ->placeholder($placeholder)
            ->rows(4)
            ->autosize()
            ->required()
            ->maxLength(3000);

        return [
            $field('activity', 'Uraian aktivitas', 'Apa yang dikerjakan hari ini dan hasilnya'),
            $field('learning', 'Pembelajaran yang diperoleh', 'Satu hal baru yang dipelajari'),
            $field('obstacle', 'Kendala yang dialami', 'Yang menghambat dan apa yang sudah dicoba'),
        ];
    }

    /**
     * @return array<Field>
     */
    public static function timeFields(string $example): array
    {
        $timezone = CompanySettingsService::getDefaultTimezone();
        // Isian dibandingkan dalam zona waktu perusahaan, bukan UTC.
        $now = static fn () => company_now()->toDateTimeString();

        return [
            DateTimePicker::make('in_at')->label('Masuk')->timezone($timezone)->seconds(false)->required()->beforeOrEqual($now)->validationMessages(['before_or_equal' => 'Jam masuk belum lewat.']),
            DateTimePicker::make('out_at')->label('Pulang')->timezone($timezone)->seconds(false)->after('in_at')->beforeOrEqual($now)->validationMessages(['before_or_equal' => 'Jam pulang belum lewat.']),
            TextInput::make('reason')->label('Alasan')->placeholder($example)->helperText('Terlihat juga oleh orangnya di riwayat absen.')->required()->maxLength(200),
        ];
    }

    private static function isSuperadmin(Attendance $record): bool
    {
        return auth()->user()->ownsCompany($record->company);
    }

    private static function owns(Attendance $record): bool
    {
        return $record->user_id === auth()->id();
    }
}
