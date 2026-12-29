<?php

namespace App\Services\Rochi\Reader;

use App\Support\PhoneNumber;
use Illuminate\Support\Str;

/**
 * Mengambil data karyawan dari balasan chat atau foto KTP.
 */
class EmployeeReader
{
    private const LABELS = [
        'name' => 'nama(?: lengkap| karyawan| peserta)?',
        'nik' => 'nik|no\.? ?ktp|nomor ktp',
        'phone' => '(?:nomor |no\.? ?)?(?:whats ?app|wa|telepon|telpon|telp|hp|handphone|ponsel)(?: aktif)?|nomor|kontak',
        'email' => 'e-?mail(?: aktif)?[^:=@]*|gmail',
        'job_title' => 'jabatan|posisi|bagian|job',
    ];

    /**
     * `sure` berarti bentuknya lengkap dan benar. Hasil foto selalu perlu dicocokkan lagi.
     *
     * @return array{fields: array<string, array{value: string, sure: bool}>, several: bool}
     */
    public function read(ScannedText $scan): array
    {
        $lines = $this->lines($scan->lines ? $this->straighten($scan->lines) : $scan->text);
        $found = array_filter($this->labelled($lines), filled(...));
        $text = implode("\n", $lines);

        preg_match_all('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', $text, $emails);
        preg_match_all('/(?<!\d)\d(?:[ .-]?\d){15}(?!\d)/', $text, $niks);
        preg_match_all('/(?<![\d+])(?:\+?62|0)[ .-]?8(?:[ .-]?\d){7,12}(?!\d)/', str_replace($niks[0], '', $text), $phones);

        $email = Str::lower($this->firstEmail($found['email'] ?? '') ?? $emails[0][0] ?? $found['email'] ?? '');
        $nik = isset($found['nik']) ? $this->digits($found['nik']) : preg_replace('/\D/', '', $niks[0][0] ?? '');
        $phone = PhoneNumber::normalize($found['phone'] ?? null) ? $found['phone'] : ($phones[0][0] ?? $found['phone'] ?? '');
        $name = $this->name($found['name'] ?? $this->loneName($lines) ?? '');

        $fields = [
            'name' => ['value' => $name, 'sure' => isset($found['name']) && preg_match('/^[\p{L} .,\'’-]{3,}$/u', $name) === 1],
            'nik' => ['value' => $nik, 'sure' => self::looksLikeNik($nik)],
            'phone' => ['value' => PhoneNumber::display(PhoneNumber::normalize($phone)) ?? trim($phone), 'sure' => PhoneNumber::normalize($phone) !== null],
            'email' => ['value' => $email, 'sure' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false],
            'job_title' => ['value' => Str::limit($found['job_title'] ?? '', 255, ''), 'sure' => true],
        ];

        return [
            'fields' => array_map(
                static fn (array $field) => [...$field, 'sure' => $field['sure'] && ! $scan->usedOcr],
                array_filter($fields, static fn (array $field) => $field['value'] !== ''),
            ),
            'several' => count(array_unique(array_map(Str::lower(...), $emails[0]))) > 1
                || count(array_unique(preg_replace('/\D/', '', $niks[0]))) > 1,
        ];
    }

    /**
     * Angka ke-7 sampai ke-12 adalah tanggal lahir. Tanggal lahir perempuan ditambah 40.
     */
    public static function looksLikeNik(string $nik): bool
    {
        return preg_match('/^[1-9]\d{5}(\d{2})(\d{2})\d{6}$/', $nik, $part) === 1
            && checkdate((int) $part[2], (int) $part[1] % 40, 2000);
    }

    /**
     * Di foto yang agak miring, "Nama" dan ": RINA" terbaca sebagai dua baris. Isinya digabung dengan label terdekat.
     *
     * @param  list<list<array{text: string, x0: float, x1: float, y: float, h: float}>>  $lines
     */
    private function straighten(array $lines): string
    {
        $texts = array_map(ScannedText::lineText(...), $lines);

        foreach ($texts as $index => $text) {
            if (! str_starts_with($text, ':')) {
                continue;
            }

            $near = array_filter(
                array_map(static fn (array $line) => abs($line[0]['y'] - $lines[$index][0]['y']), $lines),
                static fn (float $distance, int $other) => $distance < $lines[$index][0]['h'] && ! str_contains($texts[$other], ':'),
                ARRAY_FILTER_USE_BOTH,
            );

            if ($near) {
                $label = array_search(min($near), $near, true);
                $texts[$label] .= " {$text}";
                $texts[$index] = '';
            }
        }

        return implode("\n", $texts);
    }

    /**
     * @return list<string>
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map(
            // Salinan dari WhatsApp diawali waktu dan nama pengirim. Tanda * dipakai untuk huruf tebal.
            static fn (string $line) => trim(preg_replace(['/\*/', '/^\s*\[[^\]]*\d[^\]]*\]\s*[^:]{1,60}:\s*/u', '/^[\s>_•\d.)-]*(?=\p{L})/u', '/[\t\x{00A0}]+/u'], ['', '', '', ' '], $line)),
            preg_split('/\R/u', $text) ?: [],
        ), filled(...)));
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, string>
     */
    private function labelled(array $lines): array
    {
        $found = [];

        foreach ($lines as $index => $line) {
            if (! $part = $this->split($line)) {
                continue;
            }

            [$field, $value] = $part;

            // Jawaban sering ditulis di bawah pertanyaannya.
            if ($value === '' && isset($lines[$index + 1]) && ! $this->split($lines[$index + 1])) {
                $value = $lines[$index + 1];
            }

            $found[$field] = ($found[$field] ?? '') === '' ? $value : $found[$field];
        }

        return $found;
    }

    /**
     * @return array{string, string}|null
     */
    private function split(string $line): ?array
    {
        foreach (self::LABELS as $field => $label) {
            if (preg_match("/^(?:{$label})\s*(?:\([^)]*\))?\s*[:=]\s*(.*)$/iu", $line, $part)) {
                return [$field, trim($part[1])];
            }

            // Tanpa titik dua, misalnya "NIK 3500...". Nomor telepon dan email tetap dicari dari bentuknya.
            if (in_array($field, ['name', 'nik'], true) && preg_match("/^(?:{$label})\s+(.+)$/iu", $line, $part) && ($field === 'name' || preg_match('/\d{6}/', $part[1]))) {
                return [$field, trim($part[1])];
            }
        }

        return null;
    }

    private function firstEmail(string $text): ?string
    {
        return preg_match('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', $text, $match) ? $match[0] : null;
    }

    /**
     * Foto KTP sering membuat angka terbaca sebagai huruf yang mirip.
     */
    private function digits(string $text): string
    {
        $text = preg_match('/^[\dOoDIlL|SsBbGZz?\s.-]+/', $text, $match) ? $match[0] : $text;

        return preg_replace('/\D/', '', strtr($text, ['O' => '0', 'o' => '0', 'D' => '0', 'I' => '1', 'l' => '1', 'L' => '1', '|' => '1', 'S' => '5', 's' => '5', 'B' => '8', 'b' => '6', 'G' => '6', 'Z' => '2', 'z' => '2', '?' => '7']));
    }

    /**
     * @param  list<string>  $lines
     */
    private function loneName(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/^\p{Lu}[\p{L}.\'’-]*(?: \p{L}[\p{L}.\'’-]*){1,5}$/u', $line)
                && ! preg_match('/^(halo|hai|hi|selamat|assalam|baik|terima|mohon|berikut|provinsi|kabupaten|kota|jenis|agama|status|pekerjaan)/iu', $line)) {
                return $line;
            }
        }

        return null;
    }

    private function name(string $name): string
    {
        $name = Str::squish(trim($name, " \t:;,.-"));

        // KTP menulis nama dengan huruf besar semua.
        return Str::limit($name === mb_strtoupper($name) ? mb_convert_case($name, MB_CASE_TITLE) : $name, 255, '');
    }
}
