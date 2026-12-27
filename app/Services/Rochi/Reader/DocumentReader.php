<?php

namespace App\Services\Rochi\Reader;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mencari data surat dalam dua lapis: dari labelnya dulu, lalu dari polanya. Hasil lapis kedua selalu ditandai perlu dicek.
 */
class DocumentReader
{
    private const FORMS = 'PT|CV|UD|Koperasi|Firma|Yayasan|Perum|Perumda|PD';

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    public function __construct(private ItemTable $table) {}

    /**
     * @param  list<string>  $ownDetails  Nama, email, dan telepon perusahaan sendiri, supaya kop surat sendiri tidak terbaca sebagai pihak lain.
     * @param  list<string>  $knownParties  Nama klien atau pemasok yang sudah tercatat.
     */
    public function read(ScannedText $scan, array $ownDetails = [], array $knownParties = []): ReadResult
    {
        $text = $this->clean($scan->text);
        ['items' => $items, 'skipped' => $skipped] = $this->table->read(new ScannedText($text, $scan->lines, $scan->usedOcr));
        $own = array_values(array_filter(array_map(self::simplify(...), $ownDetails), static fn (string $value) => strlen($value) >= 4));

        $fields = array_filter([
            'party' => $this->party($text, $own, $knownParties),
            'contact' => $this->contact($text, $own),
            'address' => $this->address($text, $own),
            'delivery_address' => $this->labelled($text, 'alamat\s*(?:pengiriman|kirim)|kirim\s*ke|dikirim\s*ke|ship(?:ping)?\s*(?:to|address)|deliver(?:y)?\s*(?:to|address)'),
            'phone' => $this->phone($text, $own),
            'email' => $this->email($text, $own),
            'number' => $this->number($text),
            'subject' => $this->labelled($text, 'perihal|hal|subject|proyek|project|nama\s*(?:proyek|pekerjaan)'),
            'due_date' => $this->dueDate($text),
            'tax_rate' => $this->taxRate($text),
            'date' => $this->documentDate($text),
            'position' => $this->position($text),
            ...$this->taxHandling($text, $items),
            'validity' => $this->labelled($text, 'masa\s*berlaku(?:\s*penawaran)?|validity'),
            'lead_time' => $this->labelled($text, '(?:waktu\s*(?:pengerjaan|pengiriman|penyerahan)(?:\s*\/\s*(?:pengerjaan|pengiriman|penyerahan))?(?:\s*\(lead\s*time\))?|lead\s*time|delivery\s*time)'),
            'payment_terms' => $this->labelled($text, '(?:skema|syarat|cara|termin|metode)\s*pembayaran(?:\s*\([^)]*\))?|terms?\s*of\s*payment|payment\s*terms?|top'),
            'delivery_terms' => $this->labelled($text, 'kondisi\s*pengiriman(?:\s*(?:&|dan)\s*pajak)?|delivery\s*terms?|incoterms?'),
            'warranty' => $this->labelled($text, 'garansi(?:\s*(?:&|dan)\s*layanan\s*purna\s*jual)?|warranty'),
        ]);

        $isMismatched = $this->isMismatched($text, $items);
        $warnings = $this->warnings($items, $scan->usedOcr, $isMismatched);

        foreach ($skipped as $item) {
            $warnings[] = 'Baris ringkasan "' . Str::limit(trim(preg_replace('/\bterlampir.*/is', '', Str::before($item['description'], "\n"))), 40) . '" tidak dimasukkan karena rinciannya sudah ada di daftar.';
        }

        return new ReadResult($fields, $items, $warnings, $scan->usedOcr, $isMismatched || $scan->usedOcr);
    }

    /**
     * Buang cap waktu dan nama pengirim yang ikut tersalin dari WhatsApp.
     */
    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\u{200E}", "\u{202F}"], ["\n", "\n", ' ', '', ' '], $text);
        $text = preg_replace('/^\[?\d{1,2}[\/.]\d{1,2}[\/.]\d{2,4},?\s+\d{1,2}[.:]\d{2}(?:[.:]\d{2})?(?:\s*[ap]m)?\]?\s*(?:-\s*)?[^:\n]{1,40}:\s*/imu', '', $text);

        // Teks yang disalin dari PDF sering menaruh "Nomor" dan ": 218/..." di baris terpisah.
        $text = preg_replace('/[ \t]*\n[ \t]*(?=:[ \t]*[^\s:])/', ' ', $text);

        return preg_replace('/ {2,}/', ' ', $text);
    }

    private static function simplify(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);

        if (strlen($digits) >= 8 && strlen($digits) > strlen(preg_replace('/[^a-z]/i', '', $value))) {
            return preg_replace('/^(62|0)/', '', $digits);
        }

        $value = preg_replace('/^\s*(' . self::FORMS . ')\b\.?|\bcompany\b/i', '', $value);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($value)));
    }

    private static function isOwn(string $value, array $own): bool
    {
        $value = self::simplify($value);

        return $value !== '' && collect($own)->contains(static fn (string $name) => str_contains($value, $name));
    }

    private static function found(?string $value, bool $isSure = true, ?string $note = null): ?array
    {
        $value = trim((string) $value, " \t\n,;:");

        return $value === '' ? null : ['value' => $value, 'sure' => $isSure, 'note' => $note];
    }

    private function party(string $text, array $own, array $knownParties): ?array
    {
        $flat = ' ' . self::simplify(preg_replace('/\s+/', ' ', $text)) . ' ';

        $known = collect($knownParties)
            ->filter(static fn (string $name) => strlen(self::simplify($name)) >= 4 && ! self::isOwn($name, $own))
            ->sortByDesc(static fn (string $name) => strlen($name))
            ->first(static fn (string $name) => str_contains($flat, ' ' . self::simplify($name) . ' '));

        if ($known) {
            return self::found($known);
        }

        $label = $this->labelled($text, 'nama\s*(?:perusahaan|pt|cv|badan\s*usaha|vendor|supplier|pemasok|client|klien|customer)|perusahaan|vendor|supplier|pemasok|client|klien|customer|pembeli|pelanggan');

        if ($label && ! self::isOwn($label['value'], $own) && preg_match('/\p{L}{3}/u', $label['value'])) {
            return $label;
        }

        preg_match_all('/(?<![\p{L}.])(?:' . self::FORMS . ')\b\.?[ \t]+[\p{Lu}\d][^\n\t,;:()|]*/u', $text, $matches);

        $names = collect($matches[0])
            ->map(static fn (string $name) => trim(preg_replace('/\s+(?:bersama|dengan|untuk|yang|dari|selaku|berikut|mengajukan|meminta|di)\b.*$/iu', '', $name), ' .-'))
            ->reject(static fn (string $name) => self::isOwn($name, $own) || mb_strlen($name) > 80 || strlen(self::simplify($name)) < 3);

        return self::found($names->first(), $names->unique(self::simplify(...))->count() === 1, 'dikenali dari bentuk usahanya (PT, CV, dan sejenisnya)');
    }

    private function labelled(string $text, string $label): ?array
    {
        if (! preg_match('/^(.*?)(?<![\p{L}])(?:' . $label . ')[ \t]*[:=][ \t]*([^\n\t]+)((?:\n[^\n]+)?)/imu', $text, $match)) {
            return null;
        }

        // Label di tengah kalimat panjang biasanya bukan label.
        if (mb_strlen(trim($match[1], " \t•-*0123456789.)")) > 60) {
            return null;
        }

        $value = trim($match[2]);
        $next = trim($match[3]);

        // Kalimat yang belum selesai diteruskan ke baris berikutnya.
        if ($next !== '' && mb_strlen($value) > 40 && ! preg_match('/[.;]$/', $value) && preg_match('/^\p{Ll}/u', $next)) {
            $value .= ' ' . $next;
        }

        return self::found($value);
    }

    private function contact(string $text, array $own): ?array
    {
        // Surat dari klien ditujukan ke orang kita, jadi nama di bawah nama perusahaan sendiri bukan PIC klien.
        $lines = explode("\n", $text);

        foreach ($lines as $i => $line) {
            if (preg_match('/(?<![\p{L}])(u\.?\s?p|attn|pic|kepada)\b/iu', $line)
                && collect(array_slice($lines, max(0, $i - 3), $i ? min(3, $i) : 0))->contains(static fn (string $before) => ! preg_match('/@|\d{4}/', $before) && self::isOwn($before, $own))) {
                unset($lines[$i]);
            }
        }

        $text = implode("\n", $lines);

        if (preg_match('/(?<![\p{L}])(?:u\.?\s?p\.?(?:\s*\/\s*pic)?|attn\.?|attention|pic|kontak|contact\s*person|cp)[ \t]*[:.][ \t]*([^\n\t,;]+)/iu', $text, $match) && preg_match('/\p{L}{2}/u', $match[1])) {
            return self::found(mb_substr($match[1], 0, 120));
        }

        if (preg_match('/kepada(?:\s*yth\.?)?[ \t]*[:.,]?\s*((?:bapak|ibu|bpk\.?|sdr\.?|sdri\.?|mr\.?|mrs\.?|ms\.?)\s+[^\n\t,;]+)/iu', $text, $match)) {
            return self::found(mb_substr($match[1], 0, 120));
        }

        return preg_match('/^((?:bapak|ibu|bpk\.?|pak|bu)\s+\p{Lu}[^\n\t,;:]{1,60})$/imu', $text, $match)
            ? self::found($match[1], false)
            : null;
    }

    private function address(string $text, array $own): ?array
    {
        preg_match_all('/(?:(?<=^|\n|\t|, |: ))(?:alamat[ \t]*:[ \t]*)?((?:Jl|Jln|Jalan|Kawasan|Komplek|Kompleks|Ruko|Gedung|Perumahan|Desa|Dusun)\b\.?[^\n\t]+)/iu', $text, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[1] as [$address, $offset]) {
            $before = array_slice(explode("\n", substr($text, 0, $offset)), -3);

            // Alamat di bawah nama sendiri adalah alamat kita.
            $isOurs = self::isOwn($address, $own) || collect($before)->contains(static fn (string $line) => self::isOwn($line, $own) || preg_match('/(main|branch)\s*office|workshop/i', $line));

            if (! $isOurs) {
                return self::found(mb_substr($address, 0, 500), false);
            }
        }

        return null;
    }

    private function phone(string $text, array $own): ?array
    {
        preg_match_all('/(?<![\d.])(?:\+?62|\(?0)[\s-]?\d{2,4}\)?(?:[\s-]?\d){5,9}(?!\d)/', $text, $matches);

        $phone = collect($matches[0])->first(static fn (string $phone) => ! in_array(self::simplify($phone), $own, true));

        return self::found($phone, false);
    }

    private function email(string $text, array $own): ?array
    {
        preg_match_all('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $text, $matches);

        return self::found(collect($matches[0])->first(static fn (string $email) => ! in_array(self::simplify($email), $own, true)));
    }

    private function number(string $text): ?array
    {
        $label = '(?:(?:no|nomor|number)\.?[ \t]*(?:po|purchase\s*order|spk|sph|surat(?:\s*(?:jalan|penawaran))?|penawaran|quotation|rfq|ref|dokumen|order)?|(?:po|purchase\s*order|spk|quotation|rfq)[ \t]*(?:no|nomor|number)?\.?)';

        preg_match_all('/(?:^|[\t(])[ \t]*' . $label . '[ \t]*[:#=][ \t]*([^\n\t,;]*\d[^\n\t,;]*)/imu', $text, $matches);

        $number = collect($matches[1])->map(static fn (string $value) => trim($value))->first(static fn (string $value) => mb_strlen($value) <= 50 && ! preg_match('/^(\+?62|08)\d/', $value));

        return self::found($number);
    }

    private function dueDate(string $text): ?array
    {
        $value = $this->labelled($text, 'batas\s*pengiriman|(?:tanggal|tgl\.?)\s*(?:kirim|pengiriman|dibutuhkan|tiba)|delivery\s*date|due\s*date|required\s*date|dibutuhkan\s*tanggal')['value'] ?? '';

        return self::found(self::date($value)?->toDateString());
    }

    private static function date(string $value): ?CarbonImmutable
    {
        try {
            if (preg_match('/(\d{1,2})[\s-]+(\p{L}{3})\p{L}*\.?[\s-]+(\d{4})/u', $value, $match) && $month = self::MONTHS[mb_strtolower($match[2])] ?? null) {
                return checkdate($month, (int) $match[1], (int) $match[3]) ? CarbonImmutable::create((int) $match[3], $month, (int) $match[1]) : null;
            }

            if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $value, $match) && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
                return CarbonImmutable::create((int) $match[1], (int) $match[2], (int) $match[3]);
            }

            if (preg_match('/(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})/', $value, $match) && checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
                return CarbonImmutable::create((int) $match[3], (int) $match[2], (int) $match[1]);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function documentDate(string $text): ?array
    {
        $value = preg_match('/^(?:[\p{L} .]{3,40},[ \t]*|(?:tanggal|tgl\.?|date)(?:[ \t]+(?:surat|dokumen|po|penawaran))?[ \t]*:[ \t]*)(\d[^\n\t]{5,30})$/imu', $text, $match) ? $match[1] : '';

        return self::found(self::date($value)?->toDateString());
    }

    /**
     * Jabatan ditulis di antara nama orang dan nama perusahaannya.
     */
    private function position(string $text): ?array
    {
        return preg_match('/^[ \t]*(?:bapak|ibu|bpk\.?|sdr\.?|sdri\.?|mr\.?|mrs\.?|ms\.?)[ \t]+[^\n]{2,60}\n[ \t]*(?!(?:' . self::FORMS . ')\b)([\p{L}][^\n:\t\d]{2,58}?)[ \t]*\n[ \t]*(?:' . self::FORMS . ')\b/imu', $text, $match)
            ? self::found($match[1])
            : null;
    }

    /**
     * Grand total lebih bisa dipercaya daripada kalimat catatan, karena catatannya sering sisa dari surat lama.
     *
     * @return array<string, array{value: string, sure: bool, note: ?string}|null>
     */
    private function taxHandling(string $text, array $items): array
    {
        preg_match_all('/(?:(\p{L}+)\s+)?(?:termasuk|includ(?:e|es|ed|ing)|incl?\.?)\s+(?:ppn|vat|pajak)\b/iu', $text, $matches);

        $isNegated = collect($matches[1])->map(static fn (string $word) => in_array(mb_strtolower($word), ['belum', 'tidak', 'tanpa', 'bukan', 'not'], true));
        $saysIncluded = $isNegated->contains(false);
        $rate = (float) ($this->taxRate($text)['value'] ?? 0);
        $sum = self::sum($items);
        $grandTotal = $this->grandTotal($text);
        $isAddedOnTop = $rate && $sum && $grandTotal && abs($grandTotal - $sum * (1 + $rate / 100)) < 2;

        if (! $saysIncluded) {
            return [];
        }

        if ($isAddedOnTop) {
            return ['tax_note' => self::found('Catatannya menyebut harga sudah termasuk PPN, tetapi grand total ' . self::rupiah($grandTotal) . ' adalah jumlah barang ' . self::rupiah($sum) . " ditambah PPN {$rate}%. Portal mengikuti grand total. Pastikan mana yang benar", false)];
        }

        if ($isNegated->contains(true)) {
            return ['tax_note' => self::found('Dokumen menyebut "sudah" dan "belum" termasuk PPN. Pastikan mana yang benar', false)];
        }

        return [
            'tax_included' => self::found('1', false),
            'tax_note' => self::found('Dokumen menyebut harga sudah termasuk PPN, jadi pajak tidak ditambahkan lagi', false),
        ];
    }

    private static function sum(array $items): float
    {
        return (float) collect($items)->sum(static fn (array $item) => ($item['quantity'] ?? 0) * ($item['unit_price'] ?? 0));
    }

    private static function rupiah(float $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }

    private function taxRate(string $text): ?array
    {
        return preg_match('/\b(?:ppn|vat)\s*\(?\s*(\d{1,2}(?:[.,]\d{1,2})?)\s*%/i', $text, $match)
            ? self::found((string) (float) str_replace(',', '.', $match[1]))
            : null;
    }

    /**
     * @return list<string>
     */
    private function warnings(array $items, bool $usedOcr, bool $isMismatched): array
    {
        $warnings = [];

        if ($usedOcr) {
            $warnings[] = 'Dokumen ini dibaca dari gambar, jadi angka dan ejaannya bisa meleset. Cocokkan semuanya dengan aslinya.';
        }

        if (! $items) {
            $warnings[] = 'Daftar barang tidak ditemukan. Isi barangnya sendiri di bawah.';

            return $warnings;
        }

        foreach ($items as $i => $item) {
            if ($item['problem']) {
                $warnings[] = 'Barang ' . ($i + 1) . ' (' . Str::limit(str_replace("\n", ', ', $item['description']), 40) . '): ' . $item['problem'] . '.';
            }
        }

        $withoutCode = collect($items)->whereNull('code')->count();

        if ($withoutCode && $withoutCode < count($items)) {
            $warnings[] = "Kode barang tidak terbaca di {$withoutCode} baris.";
        }

        if ($isMismatched) {
            $warnings[] = 'Hasil penjumlahan barang (' . self::rupiah(self::sum($items)) . ') tidak sama dengan total di dokumen. Mungkin ada barang yang terlewat, diskon, atau angka yang salah baca.';
        }

        return $warnings;
    }

    private function isMismatched(string $text, array $items): bool
    {
        $sum = self::sum($items);
        $grandTotal = $this->grandTotal($text);
        $stated = $grandTotal ? [$grandTotal] : $this->statedTotals($text);
        $rate = (float) ($this->taxRate($text)['value'] ?? 0);

        return $sum > 0 && $stated && ! collect($stated)->contains(static fn (float $total) => abs($total - $sum) < 2 || abs($total - $sum * (1 + $rate / 100)) < 2);
    }

    private function grandTotal(string $text): ?float
    {
        return preg_match_all('/grand\s*total[^\n\d]*?((?:rp\.?\s*)?\d[\d.,]{4,})\s*$/imu', $text, $matches) ? Amount::parse(end($matches[1])) : null;
    }

    /**
     * @return list<float>
     */
    private function statedTotals(string $text): array
    {
        preg_match_all('/^(?!.*sub\s*-?\s*total).*?(?:total|jumlah)[^\n\d]*?((?:rp\.?\s*)?\d[\d.,]{4,})\s*$/imu', $text, $matches);

        return array_values(array_filter(array_map(Amount::parse(...), $matches[1])));
    }
}
