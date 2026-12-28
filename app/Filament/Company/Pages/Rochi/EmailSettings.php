<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Models\Company;
use App\Models\Rochi\MailSetting;
use App\Services\Rochi\PortalMail;
use App\Support\PortalTheme;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class EmailSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $slug = 'pengiriman-email';

    protected static ?string $title = 'Pengiriman email';

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static string $view = 'filament.company.rochi.email-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $company = Filament::getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function getSubheading(): string
    {
        $setting = $this->setting();

        return $setting
            ? "Aktif. Kata sandi sementara dan notifikasi portal dikirim dari {$setting->email}."
            : 'Belum aktif. Kata sandi sementara masih harus Anda kirim sendiri.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('turnOff')
                ->label('Matikan')
                ->color('gray')
                ->visible(fn () => $this->setting() !== null)
                ->requiresConfirmation()
                ->modalHeading('Matikan pengiriman email?')
                ->modalDescription('Alamat dan kata sandi aplikasinya dihapus dari portal. Notifikasi tetap muncul di dalam portal.')
                ->modalSubmitActionLabel('Matikan')
                ->action(function () {
                    $this->setting()?->delete();
                    $this->fillForm();
                }),
        ];
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Section::make('Akun pengirim')
                ->description('Sebaiknya pakai Gmail khusus perusahaan, bukan email pribadi.')
                ->schema([
                    TextInput::make('email')->label('Email pengirim')->email()->required()->maxLength(255)->autocomplete(false),
                    TextInput::make('sender_name')->label('Nama pengirim')->helperText('Nama yang dilihat karyawan di kotak masuknya.')->required()->maxLength(120),
                    TextInput::make('password')
                        ->label('Kata sandi aplikasi')
                        ->helperText(fn () => new HtmlString(($this->setting() ? 'Sudah tersimpan. Isi hanya kalau ingin menggantinya. ' : '') . 'Untuk Gmail isinya 16 huruf dari <a class="font-medium underline" href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener noreferrer">halaman kata sandi aplikasi Google</a>, bukan kata sandi Gmail biasa. Verifikasi 2 langkah di akun itu harus sudah menyala.'))
                        ->password()
                        ->revealable()
                        ->required(fn () => $this->setting() === null)
                        ->maxLength(255)
                        ->autocomplete('new-password')
                        ->columnSpanFull(),
                ])->columns(),
            Section::make('Server email')
                ->description('Sudah terisi untuk Gmail. Ubah hanya kalau memakai penyedia lain.')
                ->collapsed()
                ->schema([
                    TextInput::make('host')->label('Alamat server')->required()->regex('/^[A-Za-z0-9.-]+$/')->maxLength(255),
                    Select::make('port')->label('Port')->options([465 => '465', 587 => '587'])->selectablePlaceholder(false)->required(),
                ])->columns(),
        ]);
    }

    /**
     * Setelan baru disimpan setelah email percobaannya diterima server, supaya yang tersimpan pasti jalan.
     */
    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $setting = $this->setting() ?? new MailSetting(['company_id' => Filament::getTenant()->id]);

        // Google menampilkan kata sandi aplikasi dalam empat kelompok berspasi.
        $password = $data['host'] === 'smtp.gmail.com' ? preg_replace('/\s+/', '', (string) $data['password']) : $data['password'];
        $setting->fill([...$data, 'password' => filled($password) ? $password : $setting->password]);

        $to = auth()->user()->email;
        $failure = PortalMail::send($setting, $to, 'Email portal sudah aktif', "Ini email percobaan dari portal {$setting->sender_name}.\n\nMulai sekarang kata sandi sementara dan notifikasi portal dikirim otomatis lewat email.");

        if ($failure) {
            throw ValidationException::withMessages(['data.password' => "{$failure} Setelannya belum disimpan."]);
        }

        $setting->save();
        $this->fillForm();

        Notification::make()->success()->title('Pengiriman email aktif')->body("Email percobaan dikirim ke {$to}. Periksa juga folder spam.")->persistent()->send();
    }

    private function setting(): ?MailSetting
    {
        return MailSetting::of(Filament::getTenant());
    }

    private function fillForm(): void
    {
        $setting = $this->setting();

        // Kata sandi yang tersimpan tidak pernah dikirim balik ke browser.
        $this->form->fill([
            'email' => $setting?->email,
            'sender_name' => $setting?->sender_name ?? PortalTheme::brandName(),
            'password' => null,
            'host' => $setting?->host ?? 'smtp.gmail.com',
            'port' => $setting?->port ?? 465,
        ]);
    }
}
