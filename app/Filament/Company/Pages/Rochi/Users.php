<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\PortalApp;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\User;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\TeamService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
                    TextInput::make('name')->label('Nama')->required()->maxLength(255),
                    TextInput::make('email')->label('Email untuk login')->email()->required()->maxLength(255)->unique(User::class, 'email'),
                    ...self::passwordFields(),
                    ...self::accessFields(),
                ])
                ->action(function (array $data, TeamService $team) {
                    $team->addMember(auth()->user(), Filament::getTenant(), $data);

                    Notification::make()->success()->title("{$data['name']} sudah bisa login")->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        /** @var Company $company */
        $company = Filament::getTenant();

        return $table
            ->query(static fn () => User::query()->whereKey($company->fresh()->allUsers()->pluck('id')))
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama')->description(static fn (User $record) => $record->email)->searchable(['name', 'email'])->weight('medium'),
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Jabatan')
                    ->state(static fn (User $record) => self::employeeshipOf($record, $company)?->job_title)
                    ->description(static fn (User $record) => self::employeeshipOf($record, $company)?->employee_number)
                    ->placeholder('Belum diisi'),
                Tables\Columns\TextColumn::make('role')
                    ->label('Peran')
                    ->state(static fn (User $record) => $record->ownsCompany($company)
                        ? 'Superadmin'
                        : self::roles()[$company->users()->whereKey($record->id)->first()?->employeeship->role] ?? 'Belum diatur'),
                Tables\Columns\TextColumn::make('member_type')
                    ->label('Status')
                    ->state(static fn (User $record) => $record->ownsCompany($company) ? null : self::typeOf($record, $company)),
                Tables\Columns\TextColumn::make('apps')
                    ->label('Aplikasi')
                    ->state(static fn (User $record) => implode(', ', array_map(static fn (PortalApp $app) => $app->getLabel(), AppAccess::appsFor($record, $company))))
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
                        ...(self::employeeshipOf($record, $company)?->only(['job_title', 'employee_number']) ?? []),
                        'role' => $company->users()->whereKey($record->id)->first()?->employeeship->role,
                        'member_type' => self::typeOf($record, $company)->value,
                        'apps' => array_column(AppAccess::appsFor($record, $company), 'value'),
                    ])
                    ->form(self::accessFields())
                    ->action(static function (User $record, array $data, TeamService $team) use ($company) {
                        $team->changeAccess($company, $record, $data['role'], $data['apps'], MemberType::from($data['member_type']), Arr::only($data, ['job_title', 'employee_number']));

                        Notification::make()->success()->title("Akses {$record->name} diubah")->send();
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('changePassword')
                        ->label('Ganti kata sandi')
                        ->modalHeading(static fn (User $record) => "Ganti kata sandi {$record->name}")
                        ->modalSubmitActionLabel('Simpan')
                        ->form(self::passwordFields())
                        ->action(static function (User $record, array $data, TeamService $team) {
                            $team->changePassword($record, $data['password']);

                            Notification::make()->success()->title("Kata sandi {$record->name} diganti")->send();
                        }),
                    Tables\Actions\Action::make('remove')
                        ->label('Cabut akses')
                        ->color('danger')
                        ->hidden(static fn (User $record) => $record->ownsCompany($company))
                        ->requiresConfirmation()
                        ->modalDescription(static fn (User $record) => "{$record->name} tidak bisa membuka portal lagi. Dokumen yang pernah dibuatnya tetap ada.")
                        ->action(static fn (User $record, TeamService $team) => $team->removeMember($company, $record)),
                ])->label('Tindakan lain')->tooltip('Tindakan lain'),
            ]);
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
            TextInput::make('employee_number')->label('Nomor karyawan')->helperText('Jabatan dan nomor ini tampil di kartu identitas. Boleh dikosongkan.')->maxLength(40),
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

    private static function passwordFields(): array
    {
        return [
            TextInput::make('password')->label('Kata sandi')->password()->revealable()->required()->rule(Password::min(8))->confirmed()->autocomplete('new-password'),
            TextInput::make('password_confirmation')->label('Ulangi kata sandi')->password()->revealable()->required()->dehydrated(false)->autocomplete('new-password'),
        ];
    }
}
