<?php

use App\Filament\Company\Resources\Common\OfferingResource\Pages\CreateOffering;
use App\Filament\Company\Resources\Common\OfferingResource\Pages\EditOffering;
use App\Models\Common\Offering;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

it('saves a catalog item without asking for accounting accounts', function () {
    livewire(CreateOffering::class)
        ->fillForm(['type' => 'product', 'name' => 'Kabel uji', 'price' => '1,250,000.00', 'attributes' => ['Sellable', 'Purchasable']])
        ->assertFormFieldIsHidden('income_account_id')
        ->assertFormFieldIsHidden('expense_account_id')
        ->call('create')
        ->assertHasNoFormErrors();

    $offering = Offering::query()->where('name', 'Kabel uji')->sole();

    expect($offering->incomeAccount->name)->toBe('Uncategorized Income')
        ->and($offering->expenseAccount->name)->toBe('Uncategorized Expense');
});

it('stores an uploaded catalog photo', function () {
    Storage::fake('public');
    $offering = Offering::factory()->for($this->testCompany)->create(['sellable' => true, 'income_account_id' => null]);

    livewire(EditOffering::class, ['record' => $offering->getRouteKey()])
        ->fillForm(['image' => UploadedFile::fake()->image('foto.png')])
        ->call('save')
        ->assertHasNoFormErrors();

    Storage::disk('public')->assertExists($offering->refresh()->image);
});

it('still asks for the account when the accounting menu is on', function () {
    config(['portal.show_accounting_menu' => true]);

    livewire(CreateOffering::class)
        ->fillForm(['type' => 'product', 'name' => 'Kabel uji', 'price' => '10.00', 'attributes' => ['Sellable']])
        ->call('create')
        ->assertHasFormErrors(['income_account_id' => 'required']);
});
