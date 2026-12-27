<?php

namespace App\Console\Commands;

use App\Enums\Common\OfferingType;
use App\Enums\Setting\EntityType;
use App\Models\Common\Offering;
use App\Models\Company;
use App\Models\Locale\State;
use App\Models\Setting\CompanyProfile;
use App\Scopes\CurrentCompanyScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FillPortalContent extends Command
{
    protected $signature = 'rochi:content
        {--company= : ID perusahaan, kosongkan untuk perusahaan pertama}';

    protected $description = 'Isi profil perusahaan dan katalog dari company profile dan katalog RHOCI 2026';

    private const SOURCE = 'data/rhoci';

    public function handle(): int
    {
        $company = $this->option('company') ? Company::find($this->option('company')) : Company::query()->orderBy('id')->first();

        if (! $company?->owner) {
            $this->error('Perusahaan belum ada. Jalankan rochi:install dulu.');

            return self::FAILURE;
        }

        auth()->setUser($company->owner);
        session(['current_company_id' => $company->id]);

        $content = require database_path(self::SOURCE . '/isi.php');

        [$filled, $added] = DB::transaction(fn (): array => [
            $this->fillProfile($company, $content),
            $this->addOfferings($company, $content),
        ]);

        $this->info($filled ? 'Profil: ' . count($filled) . ' isian ditambahkan.' : 'Profil sudah terisi, tidak ada yang diubah.');
        $this->info("Katalog: {$added} barang dan jasa ditambahkan.");
        $this->line('Isian yang sudah ada tidak ditimpa. Halaman publik diaktifkan dari Pengaturan, Profil perusahaan.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function fillProfile(Company $company, array $content): array
    {
        /** @var CompanyProfile $profile */
        $profile = CompanyProfile::query()->withoutGlobalScope(CurrentCompanyScope::class)->firstOrCreate(['company_id' => $company->id]);

        // Email bawaan pemasangan adalah email login admin, bukan alamat yang mau ditampilkan ke publik.
        if ($profile->email === $company->owner->email) {
            $profile->email = null;
        }

        $empty = array_filter($content['profile'], static fn (string $value, string $key) => blank($profile->{$key}), ARRAY_FILTER_USE_BOTH);

        foreach (['logo' => ['logo.png', 'logos/company'], 'cover_image' => ['sampul.webp', 'covers']] as $key => [$file, $directory]) {
            if (blank($profile->{$key})) {
                $empty[$key] = $this->copyImage($file, $directory);
            }
        }

        $profile->letter ??= $content['letter'];
        $profile->entity_type ??= EntityType::LimitedLiabilityCompany;
        $profile->fill($empty)->save();

        $address = $profile->address()->withoutGlobalScope(CurrentCompanyScope::class)->first();

        if ($address?->isIncomplete()) {
            $state = State::query()->where('country_id', 'ID')->where('name', $content['address']['state'])->first();

            $address->update([
                'address_line_1' => $content['address']['address_line_1'],
                'city' => $content['address']['city'],
                'state_id' => $state?->id,
            ]);
        }

        return array_keys($empty);
    }

    private function addOfferings(Company $company, array $content): int
    {
        $existing = Offering::query()->withoutGlobalScope(CurrentCompanyScope::class)->where('company_id', $company->id)->pluck('name')->all();
        $added = 0;

        foreach ($content['catalog'] as $category => $line) {
            foreach ($line['items'] as $file => $item) {
                [$name, $summary] = $item;

                if (in_array($name, $existing, true)) {
                    continue;
                }

                Offering::create([
                    'company_id' => $company->id,
                    'name' => $name,
                    'description' => $this->describe($summary, $line, in_array($file, $content['illustrations'], true)),
                    'type' => OfferingType::from($item[2] ?? 'product'),
                    'price' => 0,
                    'category' => $category,
                    'unit' => ($item[2] ?? 'product') === 'service' ? 'paket' : 'unit',
                    'image' => $this->copyImage("{$file}.webp", 'catalog'),
                    'is_published' => true,
                    'show_price' => false,
                    'sellable' => true,
                    'purchasable' => false,
                ]);

                $added++;
            }
        }

        return $added;
    }

    private function describe(string $summary, array $line, bool $isIllustration): string
    {
        $specs = collect($line['specs'])->map(static fn (string $value, string $label) => "{$label}: {$value}")->implode("\n");

        return collect([
            $summary,
            $line['intro'],
            $specs === '' ? null : "Spesifikasi umum lini ini, berbeda tiap model:\n{$specs}",
            $isIllustration ? 'Gambar layar hanya ilustrasi.' : null,
        ])->filter()->implode("\n\n");
    }

    private function copyImage(string $file, string $directory): string
    {
        $path = $directory . '/' . Str::ulid() . '-' . $file;

        Storage::disk('public')->put($path, file_get_contents(database_path(self::SOURCE . "/foto/{$file}")));

        return $path;
    }
}
