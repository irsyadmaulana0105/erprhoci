<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Company\Pages\Rochi\Users;
use App\Models\Setting\CompanyProfile;
use App\Models\User;
use App\Scopes\CurrentCompanyScope;
use App\Services\Rochi\PortalNotifier;
use App\Support\PhoneNumber;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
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

    protected function getViewData(): array
    {
        $profile = CompanyProfile::query()->withoutGlobalScope(CurrentCompanyScope::class)->orderBy('company_id')->first();

        return [
            'logo' => $profile?->hasWideLogo() ? $profile->logo_url : null,
            'isPublic' => (bool) $profile?->is_public,
        ];
    }

    protected function getEmailFormComponent(): Component
    {
        return self::loginField('email')->autofocus()->extraInputAttributes(['tabindex' => 1]);
    }

    protected function getRememberFormComponent(): Component
    {
        return Checkbox::make('remember')->label('Tetap masuk di perangkat ini')->default(true);
    }

    protected function getCredentialsFromFormData(array $data): array
    {
        return [...self::lookup($data['email']), 'password' => $data['password']];
    }

    public function forgotPasswordAction(): Action
    {
        return Action::make('forgotPassword')
            ->label('Lupa kata sandi?')
            ->link()
            ->extraAttributes(['class' => 'min-h-11'])
            ->modalHeading('Minta kata sandi baru')
            ->modalDescription('Superadmin akan menerima permintaan ini dan mengirim kata sandi sementara ke Anda.')
            ->modalSubmitActionLabel('Kirim permintaan')
            ->modalWidth('md')
            ->form([self::loginField('login')])
            ->action(function (array $data) {
                try {
                    $this->rateLimit(5, method: 'forgotPassword');
                } catch (TooManyRequestsException $exception) {
                    $this->getRateLimitedNotification($exception)?->send();

                    return;
                }

                $this->tellOwner(User::query()->where(self::lookup($data['login']))->first());

                // Jawabannya selalu sama, supaya orang luar tidak bisa menebak akun yang terdaftar.
                Notification::make()->success()->title('Permintaan dikirim')->body('Kalau akunnya terdaftar, tunggu kiriman kata sandi sementara dari superadmin.')->persistent()->send();
            });
    }

    private function tellOwner(?User $user): void
    {
        $company = $user?->currentCompany;

        if (! $company || ! $user->belongsToCompany($company) || ! Cache::add("lupa-kata-sandi:{$user->id}", true, now()->addMinutes(15))) {
            return;
        }

        PortalNotifier::send(
            $company->owner,
            $company,
            "{$user->name} lupa kata sandi",
            'Pastikan orangnya memang meminta, lalu pilih Beri kata sandi sementara di Data karyawan.',
            Users::getUrl(panel: 'company', tenant: $company),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function lookup(string $login): array
    {
        return str_contains($login, '@') ? ['email' => trim($login)] : ['phone' => PhoneNumber::normalize($login) ?? ''];
    }

    private static function loginField(string $name): TextInput
    {
        return TextInput::make($name)->label('Email atau nomor telepon')->required()->maxLength(255)->autocomplete('username');
    }
}
