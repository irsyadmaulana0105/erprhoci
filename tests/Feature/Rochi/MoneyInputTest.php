<?php

use App\Enums\Accounting\DocumentType;
use App\Filament\Company\Resources\Common\OfferingResource\Pages\CreateOffering;
use App\Filament\Company\Resources\Common\OfferingResource\Pages\EditOffering;
use App\Models\Common\Offering;
use App\Models\Setting\Currency;
use App\Services\CompanySettingsService;
use App\Utilities\Currency\CurrencyAccessor;
use App\View\Models\DocumentTotalViewModel;

use function Pest\Livewire\livewire;

function useRupiah(int $companyId): void
{
    Currency::query()->where('company_id', $companyId)->update(['enabled' => false]);
    Currency::factory()->forCurrency('IDR')->createQuietly(['company_id' => $companyId, 'enabled' => true]);
    CompanySettingsService::invalidateSettings($companyId);
}

// Setelan perusahaan disimpan di memori selama proses, jadi harus dibersihkan antartes.
afterEach(fn () => CompanySettingsService::invalidateSettings($this->testCompany->id));

it('reads and shows rupiah with dots for thousands', function (string $typed, int $cents, string $shown) {
    useRupiah($this->testCompany->id);
    expect(CurrencyAccessor::getFormCurrency())->toBe('IDR');

    livewire(CreateOffering::class)
        ->fillForm(['type' => 'product', 'name' => 'Kabel uji', 'price' => $typed, 'attributes' => ['Sellable']])
        ->call('create')
        ->assertHasNoFormErrors();

    $offering = Offering::query()->where('name', 'Kabel uji')->sole();
    expect($offering->price)->toBe($cents);

    livewire(EditOffering::class, ['record' => $offering->getRouteKey()])->assertFormSet(['price' => $shown]);
})->with([
    ['1.250.000', 125_000_000, '1.250.000,00'],
    ['1250000', 125_000_000, '1.250.000,00'],
    ['1.250.000,50', 125_000_050, '1.250.000,50'],
    ['1.250,', 125_000, '1.250,00'],
    ['0', 0, '0,00'],
]);

it('totals a rupiah quotation from the typed unit price', function () {
    useRupiah($this->testCompany->id);

    $totals = (new DocumentTotalViewModel([
        'lineItems' => [['quantity' => 2, 'unit_price' => '1.250.000']],
        'currency_code' => 'IDR',
        'discount_method' => 'per_line_item',
        'discount_computation' => 'percentage',
        'discount_rate' => null,
    ], DocumentType::Estimate))->buildViewData();

    expect($totals['grandTotal'])->toContain('2.500.000');
});

it('keeps the dollar format for dollar companies', function () {
    livewire(CreateOffering::class)
        ->fillForm(['type' => 'product', 'name' => 'Kabel uji', 'price' => '1,250.50', 'attributes' => ['Sellable']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Offering::query()->where('name', 'Kabel uji')->sole()->price)->toBe(125_050);
});
