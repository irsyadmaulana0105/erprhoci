<?php

use App\Filament\Company\Resources\Sales\EstimateResource\Pages\CreateEstimate;
use App\Models\Accounting\Adjustment;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Vendor;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\Letter;

use function Pest\Livewire\livewire;

function orderToPrint(array $attributes = []): PurchaseOrder
{
    $order = PurchaseOrder::create([
        'vendor_id' => Vendor::factory()->create(['company_id' => auth()->user()->current_company_id, 'name' => 'PT Pemasok Uji'])->id,
        'date' => today(), 'currency_code' => 'IDR', 'tax_rate' => 11, ...$attributes,
    ]);
    $order->items()->create(['code' => 'A-1', 'description' => 'Pompa <b>', 'quantity' => 2, 'unit' => 'unit', 'unit_price' => 1_000_000_00, 'sort' => 1]);
    $order->recalculateTotals();

    return $order;
}

it('locks printing until the letter is checked and again after it changes', function () {
    $order = orderToPrint();
    $url = route('rochi.print.check', ['type' => 'po', 'id' => $order->id]);
    $hash = Letter::purchaseOrder($order->fresh())->hash();

    $this->get(route('rochi.print.purchase-order', $order->id))->assertOk()
        ->assertSee('Pompa &lt;b&gt;', false)->assertSee('PT Pemasok Uji')->assertSee('PPN 11%')->assertDontSee('class="checked"', false);

    $this->postJson($url, ['hash' => 'salah'])->assertStatus(409);
    $this->postJson($url, ['hash' => $hash])->assertOk();
    expect(Letter::purchaseOrder($order->fresh())->isChecked())->toBeTrue();
    $this->get(route('rochi.print.purchase-order', $order->id))->assertSee('class="checked"', false);

    $order->items()->first()->update(['quantity' => 3]);
    expect(Letter::purchaseOrder($order->fresh())->isChecked())->toBeFalse();
});

it('does not accept a letter with empty required fields', function () {
    $note = DeliveryNote::create(['date' => today()]);
    $letter = Letter::deliveryNote($note);

    expect($letter->missing())->toContain('Klien', 'Alamat kirim', 'Daftar barang');
    $this->postJson(route('rochi.print.check', ['type' => 'surat-jalan', 'id' => $note->id]), ['hash' => $letter->hash()])->assertStatus(409);
});

it('keeps letters of another company out of reach', function () {
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    $foreign = PurchaseOrder::create(['company_id' => $other->id, 'date' => today(), 'currency_code' => 'IDR']);

    $this->postJson(route('rochi.print.check', ['type' => 'po', 'id' => $foreign->id]), ['hash' => 'x'])->assertNotFound();
});

it('prints a quotation with its notes and signatory', function () {
    $this->testCompany->profile->update(['letter' => ['quotation_name' => 'Nama Penanda Tangan', 'quotation_title' => 'Purchasing']]);
    $estimate = Estimate::create([
        'client_id' => Client::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'PT Klien Uji'])->id,
        'estimate_number' => '001/SPH/RHOCI/XII/2026', 'subject' => 'Penawaran pompa', 'date' => today(), 'expiration_date' => today()->addDays(14),
        'status' => 'draft', 'currency_code' => 'IDR', 'warranty' => '12 bulan',
    ]);
    $estimate->lineItems()->make(['description' => 'Pompa', 'quantity' => 1.5, 'unit' => 'set', 'unit_price' => 100_00, 'line_number' => 1])->save();

    $this->get(route('rochi.print.quotation', $estimate->id))->assertOk()
        ->assertSee(['001/SPH/RHOCI/XII/2026', 'PT Klien Uji', 'selama 14 hari kalender', '12 bulan', 'Nama Penanda Tangan', '1,5']);
});

it('adds PPN 11% to a quotation typed by hand and prints it', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);
    $page = livewire(CreateEstimate::class)->set('data.client_id', $client->id);
    $row = array_key_first($page->get('data.lineItems'));

    $page->set("data.lineItems.{$row}.description", 'Pompa')
        ->set("data.lineItems.{$row}.quantity", 2)
        ->set("data.lineItems.{$row}.unit_price", '100.00')
        ->call('create')
        ->assertHasNoFormErrors();

    $estimate = Estimate::sole();

    expect([(int) $estimate->subtotal, (int) $estimate->tax_total, (int) $estimate->total])->toBe([200_00, 22_00, 222_00]);
    $this->get(route('rochi.print.quotation', $estimate->id))->assertOk()->assertSee('PPN 11%');
});

it('takes the discount off before adding PPN', function (string $method) {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);
    $discount = Adjustment::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'Diskon 10%', 'category' => 'discount', 'type' => 'sales', 'computation' => 'percentage', 'rate' => 10_0000, 'status' => 'active']);
    $page = livewire(CreateEstimate::class)->set('data.client_id', $client->id)->set('data.discount_method', $method);
    $row = array_key_first($page->get('data.lineItems'));

    $page->set("data.lineItems.{$row}.description", 'Pompa')
        ->set("data.lineItems.{$row}.quantity", 2)
        ->set("data.lineItems.{$row}.unit_price", '100.00');

    $method === 'per_document'
        ? $page->set('data.discount_computation', 'percentage')->set('data.discount_rate', '10')
        : $page->set("data.lineItems.{$row}.salesDiscounts", [$discount->id]);

    $page->assertSee('199.80')->call('create')->assertHasNoFormErrors();

    $estimate = Estimate::sole();

    expect([(int) $estimate->subtotal, (int) $estimate->discount_total, (int) $estimate->tax_total, (int) $estimate->total])->toBe([200_00, 20_00, 19_80, 199_80]);
    $this->get(route('rochi.print.quotation', $estimate->id))->assertOk()->assertSeeInOrder(['Subtotal', 'Diskon', 'Total biaya (belum termasuk PPN)', 'PPN 11%', 'Grand total']);
})->with(['per_document', 'per_line_item']);
