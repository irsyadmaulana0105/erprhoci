<?php

namespace App\Services\Rochi;

use App\Models\Common\Client;
use App\Models\Common\Vendor;
use App\Utilities\Currency\CurrencyAccessor;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Memasukkan daftar PT dari Excel. PT yang namanya sudah ada diperbarui, dan sel yang kosong tidak menghapus data lama.
 */
class PartyImporter
{
    public const MAX_ROWS = 2000;

    private const HEADINGS = [
        'name' => ['nama pt', 'nama perusahaan', 'nama klien', 'nama client', 'nama pemasok', 'nama vendor', 'nama supplier', 'nama customer', 'perusahaan', 'customer', 'client', 'klien', 'vendor', 'supplier', 'pemasok', 'company', 'pt', 'nama', 'name'],
        'address' => ['alamat', 'alamat pt', 'alamat perusahaan', 'alamat lengkap', 'alamat kantor', 'address'],
        'city' => ['kota', 'kota kabupaten', 'kabupaten kota', 'kabupaten', 'city'],
        'postal_code' => ['kode pos', 'postal code', 'zip'],
        'contact' => ['pic', 'nama pic', 'up', 'kontak', 'nama kontak', 'contact', 'contact person', 'attention', 'penanggung jawab'],
        'phone' => ['telepon', 'telp', 'no telp', 'no telepon', 'nomor telepon', 'no hp', 'hp', 'whatsapp', 'wa', 'no wa', 'telp wa', 'phone'],
        'email' => ['email', 'e mail', 'alamat email'],
        'website' => ['website', 'situs web', 'web'],
        'notes' => ['catatan', 'keterangan', 'notes'],
    ];

    /**
     * @param  class-string<Client> | class-string<Vendor>  $model
     * @return array{created: int, updated: int, skipped: list<string>}
     */
    public function import(string $path, string $extension, string $model): array
    {
        $rows = $this->rows($path, $extension);
        $result = ['created' => 0, 'updated' => 0, 'skipped' => []];

        DB::transaction(function () use ($rows, $model, &$result) {
            $existing = $model::query()->get()->keyBy(static fn (Client | Vendor $party) => self::comparable($party->name));

            foreach ($rows as $number => $row) {
                $name = $row['name'] ?? '';

                if ($name === '') {
                    $result['skipped'][] = "Baris {$number}: nama PT kosong";

                    continue;
                }

                if (isset($row['email']) && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                    $result['skipped'][] = "Baris {$number}: email {$row['email']} tidak benar, data lainnya tetap masuk";
                    unset($row['email']);
                }

                $party = $existing[self::comparable($name)] ?? null;

                if ($party) {
                    $party->updateWithRelations($this->attributes($row, $party));
                    $result['updated']++;
                } else {
                    $existing[self::comparable($name)] = $model::createWithRelations($this->attributes($row, new $model));
                    $result['created']++;
                }
            }
        });

        return $result;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function rows(string $path, string $extension): array
    {
        $reader = $extension === 'csv' ? new CsvReader : new XlsxReader;
        $columns = null;
        $rows = [];

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = array_map(self::cell(...), $row->toArray());

                    if ($columns === null) {
                        // Judul kolom sering didahului baris judul tabel, jadi dicari di 15 baris pertama.
                        $columns = $this->columns($cells);

                        if ($columns === null && $number >= 15) {
                            break;
                        }

                        continue;
                    }

                    $values = array_filter(array_map(static fn (int $index) => $cells[$index] ?? '', $columns), static fn (string $value) => $value !== '');

                    if ($values !== []) {
                        $rows[$number] = $values;
                    }

                    if (count($rows) > self::MAX_ROWS) {
                        throw new UnreadableSheet('Barisnya lebih dari ' . self::MAX_ROWS . '. Bagi dulu menjadi beberapa berkas.');
                    }
                }

                if ($columns !== null) {
                    break;
                }
            }
        } catch (UnreadableSheet $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            throw new UnreadableSheet('Berkas ini tidak bisa dibuka. Simpan ulang sebagai .xlsx dari Excel lalu coba lagi.');
        } finally {
            $reader->close();
        }

        if ($columns === null) {
            throw new UnreadableSheet('Kolom nama PT tidak ditemukan. Beri judul "Nama PT" di baris pertama, atau pakai contoh Excel yang disediakan.');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, int>|null
     */
    private function columns(array $cells): ?array
    {
        $titles = array_map(self::comparable(...), $cells);
        $columns = [];

        foreach (self::HEADINGS as $field => $names) {
            foreach ($names as $name) {
                $index = array_search($name, $titles, true);

                if ($index !== false && ! in_array($index, $columns, true)) {
                    $columns[$field] = $index;

                    break;
                }
            }
        }

        // Satu kata yang kebetulan sama, misalnya judul tabel "Klien", belum tentu baris judul kolom.
        $filled = count(array_filter($cells, static fn (string $cell) => $cell !== ''));

        return isset($columns['name']) && (count($columns) > 1 || $filled === 1 && str_starts_with(self::comparable($cells[$columns['name']]), 'nama')) ? $columns : null;
    }

    private function attributes(array $row, Client | Vendor $party): array
    {
        $isClient = $party instanceof Client;
        $contact = $isClient ? $party->primaryContact : $party->contact;
        $address = $isClient ? $party->billingAddress : $party->address;
        $data = array_filter([
            'name' => mb_substr($party->name ?? $row['name'], 0, 255),
            'website' => isset($row['website']) ? mb_substr($row['website'], 0, 255) : null,
            'notes' => $row['notes'] ?? null,
        ]);

        if (! $party->exists) {
            $data['currency_code'] = CurrencyAccessor::getDefaultCurrency();

            if (! $isClient) {
                $data['type'] = 'regular';
            }
        }

        if (isset($row['contact']) || ($contact && (isset($row['phone']) || isset($row['email'])))) {
            $data[$isClient ? 'primaryContact' : 'contact'] = [
                'first_name' => mb_substr($row['contact'] ?? $contact->first_name, 0, 255),
                'last_name' => isset($row['contact']) ? null : $contact->last_name,
                'email' => $row['email'] ?? $contact?->email,
                'phones' => isset($row['phone']) ? [['type' => 'primary', 'data' => ['number' => mb_substr($row['phone'], 0, 30)]]] : ($contact->phones ?? []),
            ];
        } elseif (isset($row['phone']) || isset($row['email'])) {
            $data[$isClient ? 'primaryContact' : 'contact'] = [
                'first_name' => 'Bagian Pengadaan',
                'last_name' => null,
                'email' => $row['email'] ?? null,
                'phones' => isset($row['phone']) ? [['type' => 'primary', 'data' => ['number' => mb_substr($row['phone'], 0, 30)]]] : [],
            ];
        }

        if (isset($row['address']) || ($address?->address_line_1 && (isset($row['city']) || isset($row['postal_code'])))) {
            $data[$isClient ? 'billingAddress' : 'address'] = [
                ...($isClient ? [] : ['type' => 'general']),
                'address_line_1' => mb_substr($row['address'] ?? $address->address_line_1, 0, 255),
                'address_line_2' => isset($row['address']) ? null : $address->address_line_2,
                'country_code' => $address->country_code ?? 'ID',
                'state_id' => $address?->state_id,
                'city' => $row['city'] ?? $address?->city,
                'postal_code' => $row['postal_code'] ?? $address?->postal_code,
            ];
        }

        return $data;
    }

    private static function cell(mixed $value): string
    {
        return trim(match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value => number_format($value, 0, '', ''),
            is_scalar($value) => (string) $value,
            default => '',
        });
    }

    private static function comparable(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));
    }
}
