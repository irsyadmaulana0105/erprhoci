<?php

use App\Enums\Rochi\DeliveryNoteStatus;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages as DeliveryPages;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages as OrderPages;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Models\Common\Vendor;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(function () {
    ($this->undoRepeaterFake)();
});

it('creates a purchase order and calculates its totals', function () {
    $vendor = Vendor::factory()->create(['company_id' => $this->testCompany->id]);

    livewire(OrderPages\CreatePurchaseOrder::class)
        ->fillForm([
            'vendor_id' => $vendor->id,
            'tax_rate' => 11,
            'items' => [
                ['description' => 'Kabel', 'quantity' => 2.5, 'unit' => 'roll', 'unit_price' => '100,000.00'],
                ['description' => 'Panel', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => '30,000,000.00'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = PurchaseOrder::sole();

    expect($order->number)->toStartWith('001/PO/RHOCI/')
        ->and($order->items)->toHaveCount(2)
        ->and($order->subtotal)->toBe(30_250_000_00)
        ->and($order->tax_total)->toBe(3_327_500_00)
        ->and($order->total)->toBe(33_577_500_00);

    livewire(OrderPages\EditPurchaseOrder::class, ['record' => $order->id])
        ->fillForm(['tax_rate' => 0])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($order->fresh()->total)->toBe(30_250_000_00)
        ->and($order->items()->first()->unit_price)->toBe(100_000_00);
});

it('locks a purchase order once it is sent', function () {
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);

    livewire(OrderPages\ViewPurchaseOrder::class, ['record' => $order->id])
        ->callAction('markAsSent')
        ->assertActionVisible('markAsReceived')
        ->assertActionHidden('edit')
        ->assertActionHidden('delete')
        ->callAction('markAsReceived');

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received);
    livewire(OrderPages\EditPurchaseOrder::class, ['record' => $order->id])->assertForbidden();
});

it('rejects an arrival date before the order date', function () {
    livewire(OrderPages\CreatePurchaseOrder::class)
        ->fillForm(['date' => '2026-05-10', 'expected_date' => '2026-05-01'])
        ->call('create')
        ->assertHasFormErrors(['vendor_id' => 'required', 'expected_date']);
});

it('numbers documents per company and restarts every year', function () {
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);

    Carbon::setTestNow('2026-06-15');
    foreach (range(1, 11) as $_) {
        PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);
    }

    expect(PurchaseOrder::nextNumber($this->testCompany->id))->toBe('012/PO/RHOCI/VI/2026')
        ->and(PurchaseOrder::nextNumber($other->id))->toBe('001/PO/RHOCI/VI/2026');

    Carbon::setTestNow('2027-01-15');
    expect(PurchaseOrder::nextNumber($this->testCompany->id))->toBe('001/PO/RHOCI/I/2027');
    Carbon::setTestNow();
});

it('creates a delivery note from an estimate and records who received it', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'PT Uji']);
    $offering = Offering::factory()->for($this->testCompany)->create(['name' => 'Lampu', 'unit' => 'dus']);
    $estimate = Estimate::create([
        'client_id' => $client->id, 'estimate_number' => 'EST-1', 'date' => today(), 'expiration_date' => today()->addWeek(),
        'status' => 'accepted', 'currency_code' => 'IDR',
    ]);
    $line = $estimate->lineItems()->make(['offering_id' => $offering->id, 'description' => 'x', 'quantity' => 3, 'unit_price' => 100, 'line_number' => 1]);
    $line->save();

    $note = DeliveryNote::createFromEstimate($estimate);

    expect($note->items->sole()->only(['description', 'quantity', 'unit']))->toBe(['description' => 'Lampu', 'quantity' => '3.00', 'unit' => 'dus'])
        ->and($note->client_id)->toBe($client->id);

    livewire(DeliveryPages\ViewDeliveryNote::class, ['record' => $note->id])
        ->callAction('markAsSent')
        ->callAction('markAsReceived', ['received_by' => 'Budi'])
        ->assertHasNoActionErrors();

    expect($note->fresh())->status->toBe(DeliveryNoteStatus::Received)->received_by->toBe('Budi');
});

it('creates a delivery note through the form', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);

    livewire(DeliveryPages\CreateDeliveryNote::class)
        ->fillForm(['client_id' => $client->id])
        ->fillForm(['recipient_name' => 'Sari', 'address' => 'Jalan Uji 1', 'items' => [['description' => 'Pipa', 'quantity' => 4]]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(DeliveryNote::sole()->items->sole()->description)->toBe('Pipa');
});

it('prints documents only for the company that owns them', function () {
    $order = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR', 'number' => 'PO-CETAK']);
    $note = DeliveryNote::create(['date' => today(), 'number' => 'SJ-CETAK']);
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    $foreign = PurchaseOrder::create(['company_id' => $other->id, 'date' => today(), 'currency_code' => 'IDR']);

    $this->get(route('rochi.print.purchase-order', $order->id))->assertOk()->assertSee('PO-CETAK');
    $this->get(route('rochi.print.delivery-note', $note->id))->assertOk()->assertSee('SJ-CETAK');
    $this->get(route('rochi.print.purchase-order', $foreign->id))->assertNotFound();

    auth()->logout();
    $this->getJson(route('rochi.print.purchase-order', $order->id))->assertUnauthorized();
});
