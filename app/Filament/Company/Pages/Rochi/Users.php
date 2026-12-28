<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\PortalApp;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\MailSetting;
use App\Models\User;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\PortalMail;
use App\Services\Rochi\TeamService;
use App\Support\PhoneNumber;
use App\Support\PortalTheme;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Attributes\Locked;

class Users extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'pengguna';

    protected static ?string $title = 'Data karyawan';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static string $view = 'filament.company.rochi.users';

    public static function canAccess(): bool
    {
        $company = Filament::getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createUser')
                ->label('Tambah karyawan')
                ->modalSubmitActionLabel('Simpan')
                ->form([
                    ...self::identityFields(isNew: true),
                    ...self::accessFields(),
                ])
                ->action(function (array $data, TeamService $team) {
                    $this->issuePassword($team->addMember(auth()->user(), Filament::getTenant(), $data), $team, isNew: true);
                }),
        ];
    }

    /**
     * Ditampilkan sekali untuk dikirim ke orangnya, lalu dilupakan.
     *
     * @var array{name: string, password: string, message: string, whatsapp: ?string, email: string, mailed: bool, failure: ?string}|null
     */
    #[Locked]
    public ?array $issued = null;

    private function issuePassword(User $user, TeamService $team, bool $isNew = false): void
    {
        $password = $team->issueTemporaryPassword($user);
        $path = AppAccess::matches(AppAccess::appsFor($user, Filament::getTenant()), [PortalApp::Attendance]) ? 'absen' : 'portal';
        $message = implode("\n", array_filter([
            "Halo {$user->name}, " . ($isNew ? 'ini akun Anda untuk portal ' . PortalTheme::brandName() . '.' : 'ini kata sandi sementara yang baru untuk portal ' . PortalTheme::brandName() . '.'),
            '',
            'Alamat: ' . rtrim(config('app.url'), '/') . "/{$path}",
            "Email: {$user->email}",
            "Kata sandi sementara: {$password}",
            '',
            PortalMail::addressNote(),
            'Begitu masuk, Anda diminta membuat kata sandi sendiri. Jangan teruskan pesan ini ke orang lain.',
        ], static fn (?string $line) => $line !== null));

        $setting = MailSetting::of(Filament::getTenant());
        $failure = $setting ? PortalMail::send($setting, $user->email, 'Kata sandi sementara portal ' . PortalTheme::brandName(), $message) : null;

        $this->issued = [
            'name' => $user->name,
            'password' => $password,
            'message' => $message,
            'whatsapp' => $user->phone ? "https://wa.me/{$user->phone}?text=" . rawurlencode($message) : null,
            'email' => $user->email,
            'mailed' => $setting && ! $failure,
            'failure' => $failure,
        ];

        $this->dispatch('open-modal', id: 'kata-sandi-sementara');
    }

    public function forgetIssued(): void
    {
        $this->issued = null;
        $this->dispatch('close-modal', id: 'kata-sandi-sementara');
    }

    public function table(Table $table): Table
    {
        /** @var Company $company */
        $company = Filament::getTenant();

        return $table
            ->query(static fn () => User::query()->whereKey($company->fresh()->allUsers()->pluck('id')))
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama')->description(static fn (User $record) => new HtmlString(e($record->email) . ($record->must_change_password ? '<br>Masih memakai kata sandi sementara' : '')))->searchable(['name', 'email'])->weight('medium')->wrap()->extraAttributes(['class' => '[overflow-wrap:anywhere]']),
                Tables\Columns\TextColumn::make('phone')->label('Telepon')->formatStateUsing(static fn (string $state) => PhoneNumber::display($state))->placeholder('Belum diisi')->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Jabatan')
                    ->visibleFrom('lg')
                    ->state(static fn (User $record) => self::employeeshipOf($record, $company)?->job_title)
                    ->description(static fn (User $record) => self::employeeshipOf($record, $company)?->employee_number)
                    ->placeholder('Belum diisi'),
                Tables\Columns\TextColumn::make('role')
                    ->label('Peran')
                    ->visibleFrom('md')
                    ->state(static fn (User $record) => $record->ownsCompany($company)
                        ? 'Superadmin'
                        : self::roles()[$company->users()->whereKey($record->id)->first()?->employeeship->role] ?? 'Belum diatur')
                    ->description(static fn (User $record) => $record->ownsCompany($company) ? null : self::typeOf($record, $company)->getLabel()),
                Tables\Columns\TextColumn::make('apps')
                    ->label('Aplikasi')
                    ->visibleFrom('xl')
                    ->state(static fn (User $record) => self::appNames(AppAccess::appsFor($record, $company)))
                    ->placeholder('Belum ada')
                    ->wrap(),
            ])
            ->actions([
                Tables\Actions\Action::make('changeAccess')
                    ->label('Ubah')
                    ->modalHeading(static fn (User $record) => "Data dan akses {$record->name}")
                    ->hidden(static fn (User $record) => $record->ownsCompany($company))
                    ->modalSubmitActionLabel('Simpan')
                    ->fillForm(static fn (User $record) => [
                        ...(self::employeeshipOf($record, $company)?->only(['job_title', 'employee_number', 'start_date', 'nik']) ?? []),
                        'name' => $record->name,
                        'email' => $record->email,
                        'phone' => PhoneNumber::display($record->phone),
                        'role' => $company->users()->whereKey($record->id)->first()?->employeeship->role,
                        'member_type' => self::typeOf($record, $company)->value,
                        'apps' => array_column(AppAccess::appsFor($record, $company), 'value'),
                    ])
                    ->form([...self::identityFields(), ...self::accessFields()])
                    ->action(static function (User $record, array $data, TeamService $team) use ($company) {
                        $team->changeIdentity($record, $data);
                        $team->changeAccess($company, $record, $data['role'], $data['apps'], MemberType::from($data['member_type']), Arr::only($data, ['job_title', 'employee_number', 'start_date', 'nik']));

                        Notification::make()->success()->title("Data {$record->name} disimpan")->send();
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('temporaryPassword')
                        ->label('Beri kata sandi sementara')
                        ->hidden(static fn (User $record) => $record->ownsCompany($company))
                        ->requiresConfirmation()
                        ->modalHeading(static fn (User $record) => "Beri {$record->name} kata sandi sementara?")
                        ->modalDescription(static fn (User $record) => "Kata sandi lamanya langsung tidak berlaku. {$record->name} harus masuk lagi dengan kata sandi sementara, lalu membuat yang baru.")
                        ->modalSubmitActionLabel('Buat kata sandi')
                        ->action(fn (User $record, TeamService $team) => $this->issuePassword($record, $team)),
                    Tables\Actions\Action::make('remove')
                        ->label('Cabut akses')
                        ->color('danger')
                        ->hidden(static fn (User $record) => $record->ownsCompany($company))
                        ->requiresConfirmation()
                        ->modalDescription(static fn (User $record) => "{$record->name} tidak bisa membuka portal lagi. Dokumen yang pernah dibuatnya tetap ada.")
                        ->action(static fn (User $record, TeamService $team) => $team->removeMember($company, $record)),
                ])->label('Tindakan lain')->tooltip('Tindakan lain')->extraAttributes(['aria-label' => 'Tindakan lain']),
            ]);
    }

    /**
     * @param  array<PortalApp>  $apps
     */
    private static function appNames(array $apps): string
    {
        return count($apps) === count(PortalApp::cases())
            ? 'Semua aplikasi'
            : implode(', ', array_map(static fn (PortalApp $app) => $app->getLabel(), $apps));
    }

    private static function typeOf(User $user, Company $company): MemberType
    {
        return self::employeeshipOf($user, $company)?->member_type ?? MemberType::Employee;
    }

    private static function employeeshipOf(User $user, Company $company): ?Employeeship
    {
        return Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($user)->first();
    }

    private static function roles(): array
    {
        return ['admin' => 'Administrator', 'editor' => 'Editor'];
    }

    private static function identityFields(bool $isNew = false): array
    {
        return [
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('nik')->label('NIK')->helperText('16 angka di KTP. Hanya terlihat oleh superadmin.')->rule('digits:16')->validationMessages(['digits' => 'NIK harus 16 angka.'])->extraInputAttributes(['inputmode' => 'numeric'])->autocomplete(false)->required($isNew),
            TextInput::make('phone')
                ->label('Telepon')
                ->helperText('Pakai nomor WhatsApp, karena kata sandi sementara dikirim ke sini. Karyawan juga bisa masuk dengan nomor ini.')
                ->placeholder('Misalnya 0812 3456 7890')
                ->extraInputAttributes(['inputmode' => 'tel'])
                ->autocomplete(false)
                ->required($isNew)
                ->rule(static fn (?User $record) => static function (string $attribute, mixed $value, Closure $fail) use ($record) {
                    $phone = PhoneNumber::normalize($value);

                    match (true) {
                        $phone === null => $fail('Nomor telepon belum benar. Contohnya 0812 3456 7890.'),
                        User::query()->where('phone', $phone)->when($record, static fn ($query) => $query->whereKeyNot($record->id))->exists() => $fail('Nomor ini sudah dipakai akun lain.'),
                        default => null,
                    };
                }),
            TextInput::make('email')->label('Email untuk login')->email()->required()->maxLength(255)->unique(User::class, 'email', ignorable: static fn (?User $record) => $record),
        ];
    }

    private static function accessFields(): array
    {
        return [
            CheckboxList::make('apps')
                ->label('Aplikasi yang boleh dibuka')
                ->options(PortalApp::class)
                ->descriptions(array_combine(array_column(PortalApp::cases(), 'value'), array_map(static fn (PortalApp $app) => $app->getDescription(), PortalApp::cases())))
                ->nestedRecursiveRules([Rule::enum(PortalApp::class)])
                ->required(),
            Radio::make('member_type')
                ->label('Status')
                ->options(MemberType::class)
                ->default(MemberType::Employee->value)
                ->required(),
            TextInput::make('job_title')->label('Jabatan')->maxLength(255),
            TextInput::make('employee_number')->label('Nomor karyawan')->helperText('Jabatan dan nomor ini tampil di kartu identitas. Boleh dikosongkan.')->maxLength(40)
                ->unique(Employeeship::class, 'employee_number', modifyRuleUsing: static fn (Unique $rule, ?User $record) => $rule->where('company_id', Filament::getTenant()->id)->when($record, static fn (Unique $rule) => $rule->whereNot('user_id', $record->id)))
                ->validationMessages(['unique' => 'Nomor ini sudah dipakai orang lain.']),
            DatePicker::make('start_date')->label('Mulai bekerja')->helperText('Tercetak di surat keterangan kerja.'),
            self::roleField(),
        ];
    }

    private static function roleField(): Radio
    {
        return Radio::make('role')
            ->label('Peran')
            ->options(self::roles())
            ->descriptions([
                'admin' => 'Bisa membuat, mengubah, dan menghapus. Di Aplikasi karyawan melihat rekap semua orang.',
                'editor' => 'Bisa membuat dan mengubah. Tidak bisa menghapus PO, surat jalan, proyek, transaksi keuangan, dan pengingat. Di Aplikasi karyawan hanya melihat absennya sendiri.',
            ])
            ->default('editor')
            ->required();
    }
}
