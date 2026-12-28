<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Services\Rochi\TeamService;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class NewPassword extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'kata-sandi-baru';

    protected static ?string $title = 'Buat kata sandi baru';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.company.rochi.new-password';

    protected static string $layout = 'filament-panels::components.layout.base';

    public ?array $data = [];

    public function mount(): void
    {
        if (! auth()->user()->must_change_password) {
            $this->redirect(Overview::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            TextInput::make('password')
                ->label('Kata sandi baru')
                ->helperText('Minimal 8 karakter.')
                ->password()
                ->revealable()
                ->required()
                ->rule(Password::min(8))
                ->rule(static fn () => static function (string $attribute, mixed $value, Closure $fail) {
                    if (Hash::check((string) $value, auth()->user()->password)) {
                        $fail('Ini masih kata sandi sementara. Buat yang lain.');
                    }
                })
                ->confirmed()
                ->validationMessages(['confirmed' => 'Kedua kata sandi belum sama.'])
                ->autocomplete('new-password')
                ->autofocus(),
            TextInput::make('password_confirmation')->label('Ulangi kata sandi baru')->password()->revealable()->required()->dehydrated(false)->autocomplete('new-password'),
        ]);
    }

    public function save(TeamService $team): void
    {
        abort_unless(auth()->user()->must_change_password, 403);

        $team->changeOwnPassword($this->form->getState()['password']);

        Notification::make()->success()->title('Kata sandi baru tersimpan')->send();

        $this->redirectIntended(Overview::getUrl());
    }
}
