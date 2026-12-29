<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\MemberType;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\WorkPlace;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Illuminate\Validation\Rule;

class EmployeeSettings extends EmployeePage implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'karyawan/pengaturan';

    protected static ?string $title = 'Pengaturan';

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string $view = 'filament.company.rochi.employee-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return self::isSuperadmin();
    }

    /**
     * Ringkasan untuk kartu di beranda superadmin. Null berarti belum diatur.
     *
     * @return array<string, ?string>
     */
    public static function rules(): array
    {
        $setting = EmployeeSetting::current();
        $hours = static fn (MemberType $type) => implode(' - ', array_filter([$setting->inTimeFor($type), $setting->outTimeFor($type)])) ?: null;
        $names = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

        return [
            'Jam karyawan' => $hours(MemberType::Employee),
            'Jam magang' => $hours(MemberType::Intern),
            'Toleransi terlambat' => "{$setting->tolerance} menit",
            'Hari kerja' => implode(', ', array_intersect_key($names, array_flip(array_map(intval(...), $setting->work_days ?? [])))) ?: null,
            'Lokasi absen' => WorkPlace::query()->orderBy('name')->pluck('name')->implode(', ') ?: null,
        ];
    }

    public function mount(): void
    {
        $setting = EmployeeSetting::current();

        $this->form->fill([
            ...$setting->attributesToArray(),
            'features' => array_values(array_diff(array_column(EmployeeFeature::cases(), 'value'), $setting->disabled_features ?? [])),
        ]);
    }

    public function form(Form $form): Form
    {
        $time = static fn (string $name, string $label) => TimePicker::make($name)->label($label)->seconds(false);

        return $form->statePath('data')->schema([
            Section::make('Jam absen')
                ->description('Selama jam masuk kosong, portal tidak menghitung terlambat dan alpa.')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    $time('in_time', 'Jam masuk')->requiredWith('out_time,intern_in_time,intern_out_time')->validationMessages(['required_with' => 'Isi jam masuk karyawan dulu.']),
                    $time('out_time', 'Jam pulang'),
                    $time('intern_in_time', 'Jam masuk magang')->helperText('Kosongkan kalau sama dengan karyawan.'),
                    $time('intern_out_time', 'Jam pulang magang')->helperText('Kosongkan kalau sama dengan karyawan.'),
                    TextInput::make('tolerance')->label('Toleransi terlambat')->helperText('Lewat dari ini, terlambatnya dihitung dari jam masuk.')->suffix('menit')->integer()->minValue(0)->maxValue(240)->required(),
                    DatePicker::make('counts_from')->label('Alpa dihitung mulai')->helperText('Kosongkan untuk mulai hari ini. Hari sebelumnya tidak dihitung alpa.'),
                    CheckboxList::make('work_days')
                        ->label('Hari kerja')
                        ->options([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'])
                        ->nestedRecursiveRules(['integer', 'between:1,7'])
                        ->columns(['default' => 2, 'sm' => 4])
                        ->required()
                        ->columnSpanFull(),
                ]),
            Section::make('Penanda tangan surat keterangan kerja')
                ->description('Tercetak di bagian bawah surat. Tanda tangan dan stempelnya dibubuhkan sendiri setelah dicetak.')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('signer_name')->label('Nama')->maxLength(255)->requiredWith('signer_title'),
                    TextInput::make('signer_title')->label('Jabatan')->maxLength(255)->requiredWith('signer_name'),
                ]),
            Section::make('Fitur yang tampil')
                ->description('Yang tidak dicentang hilang dari menu semua orang, termasuk Anda. Datanya tidak dihapus dan muncul lagi saat dinyalakan. Absen, riwayat, dan profil selalu ada.')
                ->schema([
                    CheckboxList::make('features')
                        ->hiddenLabel()
                        ->options(EmployeeFeature::class)
                        ->descriptions(array_combine(array_column(EmployeeFeature::cases(), 'value'), array_map(static fn (EmployeeFeature $feature) => $feature->getDescription(), EmployeeFeature::cases())))
                        ->nestedRecursiveRules([Rule::enum(EmployeeFeature::class)]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $setting = EmployeeSetting::current();

        $setting->fill([
            ...$data,
            'work_days' => array_map(intval(...), $data['work_days']),
            'counts_from' => $data['counts_from'] ?: ($data['in_time'] ? company_today()->toDateString() : null),
            'disabled_features' => array_values(array_diff(array_column(EmployeeFeature::cases(), 'value'), $data['features'])),
        ])->save();

        Notification::make()->success()->title('Pengaturan tersimpan')->send();

        // Menu samping ikut berubah setelah halaman dimuat ulang.
        $this->redirect(self::getUrl());
    }
}
