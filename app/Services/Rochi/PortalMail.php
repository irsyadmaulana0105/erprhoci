<?php

namespace App\Services\Rochi;

use App\Mail\PortalMessage;
use App\Models\Company;
use App\Models\Rochi\MailSetting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\ExceptionInterface;
use Throwable;

class PortalMail
{
    /**
     * Mengembalikan alasan gagal, atau null kalau server email menerima pesannya.
     */
    public static function send(MailSetting $setting, string $to, string $title, string $text): ?string
    {
        config(['mail.mailers.portal' => [
            'transport' => 'smtp',
            'scheme' => $setting->port === 465 ? 'smtps' : 'smtp',
            'host' => $setting->host,
            'port' => $setting->port,
            'username' => $setting->email,
            'password' => $setting->password,
            'timeout' => 15,
            // Kata sandi tidak boleh lewat sambungan yang tidak terenkripsi.
            'require_tls' => $setting->port !== 465,
        ]]);

        try {
            Mail::purge('portal');
            Mail::mailer('portal')->to($to)->send((new PortalMessage($title, $text))->from($setting->email, $setting->sender_name));
        } catch (ExceptionInterface $exception) {
            Log::warning("Email portal gagal dikirim: {$exception->getMessage()}");

            return self::reason($exception);
        }

        return null;
    }

    /**
     * Dikirim setelah halaman selesai dimuat, supaya server email yang lambat tidak menahan pekerjaan orang.
     */
    public static function sendLater(Company $company, string $to, string $title, string $text): void
    {
        defer(static function () use ($company, $to, $title, $text) {
            if ($setting = MailSetting::of($company)) {
                self::send($setting, $to, $title, $text);
            }
        });
    }

    /**
     * Email bisa dibaca di mana saja, sedangkan alamat portal belum tentu bisa dibuka di sana.
     */
    public static function addressNote(): ?string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $isLocal = filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE);

        return $isLocal ? 'Alamat portal hanya bisa dibuka lewat Wi-Fi kantor.' : null;
    }

    /**
     * Sertifikat alamat kantor dibuat sendiri, jadi HP memperingatkan saat pertama dibuka.
     *
     * @return list<string>
     */
    public static function firstVisitNote(): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return self::addressNote() === null ? [] : [
            '',
            "Saat pertama dibuka, HP menampilkan peringatan keamanan karena portal ini hanya ada di jaringan kantor. Periksa dulu alamatnya {$host}, lalu:",
            "Android: tekan Lanjutan, lalu Lanjutkan ke {$host}.",
            'iPhone: tekan Tampilkan Detail, lalu kunjungi situs web ini.',
            '',
        ];
    }

    private static function reason(Throwable $exception): string
    {
        return str_contains($exception->getMessage(), '535') || str_contains($exception->getMessage(), 'authenticate')
            ? 'Server email menolak alamat atau kata sandi aplikasinya.'
            : 'Server email tidak bisa dihubungi atau menolak pesannya.';
    }
}
