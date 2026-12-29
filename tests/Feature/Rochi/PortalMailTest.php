<?php

use App\Filament\Company\Pages\Rochi\EmailSettings;
use App\Filament\Company\Pages\Rochi\Users;
use App\Mail\PortalMessage;
use App\Models\Rochi\MailSetting;
use App\Services\Rochi\PortalNotifier;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

use function Pest\Livewire\livewire;

const MAIL_ACCOUNT = ['email' => 'portal@example.com', 'sender_name' => 'Portal Uji', 'password' => 'abcd efgh ijkl mnop', 'host' => 'smtp.gmail.com', 'port' => 465];

function mailServerRejects(): void
{
    Mail::shouldReceive('purge')->andReturnNull();
    Mail::shouldReceive('mailer')->andThrow(new TransportException('Failed to authenticate on SMTP server. Expected response code "235" but got code "535".'));
}

function useMail(): MailSetting
{
    return MailSetting::create([...MAIL_ACCOUNT, 'company_id' => Filament::getTenant()->id]);
}

it('saves the account only after a test email is accepted and never shows the password again', function () {
    Mail::fake();
    $page = livewire(EmailSettings::class)->fillForm(MAIL_ACCOUNT)->call('save')->assertHasNoFormErrors()->assertSet('data.password', null);

    Mail::assertSent(PortalMessage::class, fn (PortalMessage $mail) => $mail->hasTo($this->testUser->email) && $mail->from[0]['address'] === 'portal@example.com');
    expect(MailSetting::sole()->password)->toBe('abcdefghijklmnop')
        ->and(DB::table('mail_settings')->value('password'))->not->toContain('abcdefgh')
        ->and($page->html())->not->toContain('abcdefghijklmnop');

    // Kolom kata sandi yang kosong berarti tetap memakai yang lama.
    livewire(EmailSettings::class)->fillForm(['sender_name' => 'Nama Lain'])->call('save')->assertHasNoFormErrors();
    expect(MailSetting::sole()->only(['sender_name', 'password']))->toBe(['sender_name' => 'Nama Lain', 'password' => 'abcdefghijklmnop']);

    livewire(EmailSettings::class)->callAction('turnOff');
    expect(MailSetting::count())->toBe(0);
});

it('keeps nothing when the mail server rejects the account', function () {
    mailServerRejects();

    livewire(EmailSettings::class)->fillForm(MAIL_ACCOUNT)->call('save')->assertHasFormErrors(['password'])->assertSee('menolak alamat atau kata sandi');
    expect(MailSetting::count())->toBe(0);
});

it('emails the temporary password to the employee', function () {
    config(['app.url' => 'https://192.168.1.10']);
    Mail::fake();
    useMail();
    $user = memberWith(['absensi']);
    $issued = livewire(Users::class)->mountTableAction('temporaryPassword', $user)->assertSee('otomatis dikirim ke anggota@example.com')->callMountedTableAction()->assertSee('Sudah dikirim ke anggota@example.com')->get('issued');

    expect($issued['mailed'])->toBeTrue();
    Mail::assertSent(PortalMessage::class, static fn (PortalMessage $mail) => $mail->hasTo('anggota@example.com') && str_contains($mail->render(), $issued['password']) && str_contains($mail->render(), 'Wi-Fi kantor'));
});

it('still shows the password when the email fails or is not set up', function () {
    Mail::fake();
    $user = memberWith(['absensi']);
    $issued = livewire(Users::class)->mountTableAction('temporaryPassword', $user)->assertSee('Pengiriman email belum aktif')->callMountedTableAction()->assertSee('aktifkan')->get('issued');
    expect($issued['mailed'])->toBeFalse()->and($issued['failure'])->toBeNull();
    Mail::assertNothingSent();

    useMail();
    mailServerRejects();
    $issued = livewire(Users::class)->callTableAction('temporaryPassword', $user)->assertSee('Emailnya belum terkirim')->get('issued');
    expect($issued['mailed'])->toBeFalse()->and($issued['password'])->not->toBeEmpty();
});

it('emails portal notifications and keeps them in the portal when the email fails', function () {
    $this->withoutDefer();
    useMail();
    $user = memberWith(['absensi']);
    Mail::fake();
    PortalNotifier::send($user, $this->testCompany, 'Tugas baru untuk Anda', 'Cek panel & kabel', 'https://portal.example/tugas');
    Mail::assertSent(PortalMessage::class, static fn (PortalMessage $mail) => $mail->hasTo($user->email) && $mail->title === 'Tugas baru untuk Anda' && str_contains($mail->render(), 'Cek panel & kabel') && str_contains($mail->render(), 'https://portal.example/tugas'));

    mailServerRejects();
    PortalNotifier::send($user, $this->testCompany, 'Tugas kedua', 'Isi', 'https://portal.example/tugas');
    expect($user->notifications()->count())->toBe(2);
});

it('lets only the owner manage the mail account', function () {
    $this->get(EmailSettings::getUrl(panel: 'company', tenant: $this->testCompany))->assertOk();
    $user = memberWith(['absensi', 'dokumen'], 'admin');
    $this->actingAs($user);
    livewire(EmailSettings::class)->assertForbidden();
});
