<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Models\Company;
use App\Models\User;
use App\Services\Rochi\TeamService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;

class Users extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'pengguna';

    protected static ?string $title = 'Pengguna';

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
                ->label('Tambah pengguna')
                ->modalSubmitActionLabel('Simpan')
                ->form([
                    TextInput::make('name')->label('Nama')->required()->maxLength(255),
                    TextInput::make('email')->label('Email untuk login')->email()->required()->maxLength(255)->unique(User::class, 'email'),
                    ...self::passwordFields(),
                    self::roleField(),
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
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable()->weight('medium'),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('role')
                    ->label('Peran')
                    ->state(static fn (User $record) => $record->ownsCompany($company)
                        ? 'Pemilik'
                        : self::roles()[$company->users()->whereKey($record->id)->first()?->employeeship->role] ?? 'Belum diatur'),
            ])
            ->actions([
                Tables\Actions\Action::make('changePassword')
                    ->label('Ganti kata sandi')
                    ->modalHeading(static fn (User $record) => "Ganti kata sandi {$record->name}")
                    ->modalSubmitActionLabel('Simpan')
                    ->form(self::passwordFields())
                    ->action(static function (User $record, array $data, TeamService $team) {
                        $team->changePassword($record, $data['password']);

                        Notification::make()->success()->title("Kata sandi {$record->name} diganti")->send();
                    }),
                Tables\Actions\Action::make('changeRole')
                    ->label('Ubah peran')
                    ->hidden(static fn (User $record) => $record->ownsCompany($company))
                    ->modalSubmitActionLabel('Simpan')
                    ->form([self::roleField()])
                    ->action(static fn (User $record, array $data) => $company->users()->updateExistingPivot($record->id, ['role' => $data['role']])),
                Tables\Actions\Action::make('remove')
                    ->label('Cabut akses')
                    ->color('danger')
                    ->hidden(static fn (User $record) => $record->ownsCompany($company))
                    ->requiresConfirmation()
                    ->modalDescription(static fn (User $record) => "{$record->name} tidak bisa membuka portal lagi. Dokumen yang pernah dibuatnya tetap ada.")
                    ->action(static fn (User $record, TeamService $team) => $team->removeMember($company, $record)),
            ]);
    }

    private static function roles(): array
    {
        return ['admin' => 'Administrator', 'editor' => 'Editor'];
    }

    private static function roleField(): Radio
    {
        return Radio::make('role')
            ->label('Peran')
            ->options(self::roles())
            ->descriptions([
                'admin' => 'Bisa membuat, mengubah, dan menghapus.',
                'editor' => 'Bisa membuat dan mengubah. Tidak bisa menghapus PO, surat jalan, proyek, dan pengingat.',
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
