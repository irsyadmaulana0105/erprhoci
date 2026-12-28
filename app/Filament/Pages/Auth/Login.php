<?php

namespace App\Filament\Pages\Auth;

use Illuminate\Contracts\Support\Htmlable;
use Wallo\FilamentCompanies\Pages\Auth\Login as BaseLogin;

class Login extends BaseLogin
{
    public static string $view = 'filament.company.rochi.login';

    protected static string $layout = 'filament-panels::components.layout.base';

    public function mount(): void
    {
        parent::mount();

        if (is_demo_environment()) {
            $this->form->fill([
                'email' => 'admin@erpsaas.com',
                'password' => 'password',
                'remember' => true,
            ]);
        }
    }

    public function getHeading(): string | Htmlable
    {
        return 'Masuk ke portal';
    }
}
