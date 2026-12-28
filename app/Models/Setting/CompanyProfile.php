<?php

namespace App\Models\Setting;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Enums\Setting\EntityType;
use App\Models\Common\Address;
use Database\Factories\Setting\CompanyProfileFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Storage;

class CompanyProfile extends Model
{
    use Blamable;
    use CompanyOwned;
    use HasFactory;

    protected $table = 'company_profiles';

    protected $fillable = [
        'company_id',
        'logo',
        'phone_number',
        'email',
        'tax_id',
        'entity_type',
        'is_public',
        'tagline',
        'about',
        'services',
        'vision',
        'mission',
        'values',
        'clients',
        'partners',
        'certifications',
        'offices',
        'instagram',
        'facebook',
        'whatsapp',
        'cover_image',
        'letter',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_type' => EntityType::class,
        'is_public' => 'boolean',
        'letter' => 'array',
    ];

    protected $appends = [
        'logo_url',
    ];

    protected function logoUrl(): Attribute
    {
        return Attribute::get(static function (mixed $value, array $attributes): ?string {
            if ($attributes['logo']) {
                return Storage::disk('public')->url($attributes['logo']);
            }

            return null;
        });
    }

    /**
     * Pecah isian "satu per baris" menjadi judul dan keterangan. Judul adalah teks sebelum titik dua pertama.
     *
     * @return list<array{title: string, text: ?string}>
     */
    public function lines(string $attribute): array
    {
        return self::splitLines((string) $this->getAttribute($attribute));
    }

    /**
     * @return list<array{title: string, text: ?string}>
     */
    private static function splitLines(string $text): array
    {
        $lines = array_filter(array_map(trim(...), explode("\n", $text)));

        return array_values(array_map(static function (string $line): array {
            [$title, $text] = [...explode(': ', $line, 2), null];

            return ['title' => $title, 'text' => $text];
        }, $lines));
    }

    /**
     * Alamat di kop surat memakai sebutan seperti di template: Main Office, Branch Office, Workshop.
     *
     * @return list<array{title: string, text: ?string}>
     */
    public function letterOffices(): array
    {
        if (filled($this->letter['offices'] ?? null)) {
            return self::splitLines($this->letter['offices']);
        }

        return array_map(static fn (array $office) => [
            ...$office,
            'title' => ['kantor utama' => 'Main Office', 'kantor cabang' => 'Branch Office'][mb_strtolower($office['title'])] ?? $office['title'],
        ], $this->lines('offices'));
    }

    /**
     * Logo yang lebar biasanya sudah memuat nama perusahaan, jadi namanya tidak perlu ditulis lagi di sebelahnya.
     */
    public function hasWideLogo(): bool
    {
        if (! $this->logo || ! Storage::disk('public')->exists($this->logo)) {
            return false;
        }

        $size = @getimagesize(Storage::disk('public')->path($this->logo));

        return $size && $size[0] >= $size[1] * 2;
    }

    /**
     * Nama, email, dan telepon sendiri, supaya pembaca dokumen tidak menganggapnya milik klien atau pemasok.
     *
     * @return list<string>
     */
    public function ownDetails(): array
    {
        return array_values(array_filter([
            $this->letter['legal_name'] ?? null,
            $this->email,
            $this->whatsapp,
            $this->phone_number,
            ...collect($this->letter)->filter(static fn (mixed $value, string $key) => str_ends_with($key, '_name'))->values(),
        ]));
    }

    public function address(): MorphOne
    {
        return $this->morphOne(Address::class, 'addressable');
    }

    protected static function newFactory(): Factory
    {
        return CompanyProfileFactory::new();
    }
}
