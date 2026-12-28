<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Services\Rochi\TeamService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class EmployeeProfile extends EmployeePage implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'karyawan/profil';

    protected static ?string $title = 'Profil saya';

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static string $view = 'filament.company.rochi.employee-profile';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(auth()->user()->only(['name', 'email', 'profile_photo_path']));
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            FileUpload::make('profile_photo_path')
                ->label('Foto')
                ->avatar()
                ->disk('public')
                ->directory('profile-photos')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(4096)
                ->helperText('JPG, PNG, atau WebP, maksimal 4 MB. Dipakai di kartu identitas.'),
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('email')->label('Email untuk login')->disabled()->dehydrated(false)->helperText('Hanya superadmin yang bisa mengubahnya.'),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = auth()->user();
        $previous = $user->profile_photo_path;

        $user->forceFill(['name' => $data['name'], 'profile_photo_path' => $data['profile_photo_path'] ?? null])->save();

        if ($previous && $previous !== $user->profile_photo_path) {
            Storage::disk('public')->delete($previous);
        }

        Notification::make()->success()->title('Profil tersimpan')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changePassword')
                ->label('Ganti kata sandi')
                ->color('gray')
                ->modalSubmitActionLabel('Simpan kata sandi')
                ->form([
                    TextInput::make('current_password')->label('Kata sandi sekarang')->password()->revealable()->required()->currentPassword()->autocomplete('current-password'),
                    TextInput::make('password')->label('Kata sandi baru')->password()->revealable()->required()->rule(Password::min(8))->confirmed()->autocomplete('new-password'),
                    TextInput::make('password_confirmation')->label('Ulangi kata sandi baru')->password()->revealable()->required()->dehydrated(false)->autocomplete('new-password'),
                ])
                ->action(static function (array $data, TeamService $team) {
                    $user = auth()->user();
                    $team->changePassword($user, $data['password']);
                    // Tanpa ini sesi yang sedang dipakai ikut keluar.
                    session()->put('password_hash_web', $user->getAuthPassword());

                    Notification::make()->success()->title('Kata sandi diganti')->send();
                }),
        ];
    }
}
