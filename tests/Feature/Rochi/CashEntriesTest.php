<?php

use App\Enums\Rochi\CashType;
use App\Filament\Company\Resources\Rochi\CashEntryResource\Pages\ManageCashEntries;
use App\Models\Common\Vendor;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Services\CompanySettingsService;
use App\Services\Rochi\TeamService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

beforeEach(fn () => useRupiah($this->testCompany));

afterEach(fn () => CompanySettingsService::invalidateSettings($this->testCompany->id));

function cashEntry(array $attributes = []): CashEntry
{
    return CashEntry::create(['type' => 'operasional', 'date' => company_today(), 'description' => 'Bensin', 'category' => 'Transportasi', 'amount' => 15_000_000, ...$attributes]);
}

it('records a purchase with a private receipt', function () {
    Storage::fake('local');

    livewire(ManageCashEntries::class)
        ->callAction('create', [
            'type' => 'capex', 'description' => 'Bor listrik', 'amount' => '1.250.000', 'date' => company_today()->toDateString(),
            'category' => 'Mesin dan alat', 'receipt' => UploadedFile::fake()->image('nota.jpg'),
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Bor listrik')
        ->assertSee('1.250.000');

    $entry = CashEntry::sole();
    expect($entry->type)->toBe(CashType::Capex)->and($entry->amount)->toBe(125_000_000);
    Storage::disk('local')->assertExists($entry->receipt);
});

it('requires a positive amount', function () {
    livewire(ManageCashEntries::class)
        ->callAction('create', ['type' => 'operasional', 'description' => 'Kosong', 'amount' => '0', 'date' => company_today()->toDateString(), 'category' => 'Gaji'])
        ->assertHasActionErrors(['amount']);
});

it('fills the unpaid rest of a purchase order', function () {
    $vendor = Vendor::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'CV Pemasok Uji']);
    $project = Project::create(['name' => 'Gudang', 'start_date' => today(), 'end_date' => today()]);
    $order = PurchaseOrder::create(['date' => today(), 'status' => 'sent', 'currency_code' => 'IDR', 'vendor_id' => $vendor->id, 'project_id' => $project->id, 'total' => 100_000_000]);
    cashEntry(['purchase_order_id' => $order->id, 'amount' => 40_000_000]);

    livewire(ManageCashEntries::class)
        ->mountAction('create')
        ->setActionData(['purchase_order_id' => $order->id])
        ->assertActionDataSet(['amount' => '600.000,00', 'paid_to' => 'CV Pemasok Uji', 'project_id' => $project->id, 'description' => "Pembayaran PO {$order->number}"]);

    cashEntry(['purchase_order_id' => $order->id, 'amount' => 60_000_000]);
    livewire(ManageCashEntries::class)
        ->mountAction('create')
        ->setActionData(['purchase_order_id' => $order->id])
        ->assertActionDataSet(['amount' => null])
        ->assertNotified("PO {$order->number} sudah tercatat penuh");
});

it('totals money in and out for the chosen tab and month', function () {
    $project = Project::create(['name' => 'Gudang', 'start_date' => today(), 'end_date' => today()]);
    cashEntry();
    cashEntry(['amount' => 5_000_000, 'project_id' => $project->id]);
    cashEntry(['type' => 'gaji', 'amount' => 300_000_000]);
    cashEntry(['type' => 'capex', 'amount' => 100_000_000]);
    cashEntry(['type' => 'pemasukan', 'amount' => 900_000_000]);
    cashEntry(['type' => 'reimburse', 'amount' => 7_000_000, 'is_paid' => false]);
    $old = cashEntry(['date' => company_today()->subMonths(2)]);

    livewire(ManageCashEntries::class)
        ->assertCanNotSeeTableRecords([$old])
        ->assertCountTableRecords(6)
        ->assertSeeInOrder(['Masuk', '9.000.000,00', 'Keluar', '4.200.000,00', 'Selisih', '4.800.000,00', 'Reimburse belum diganti', '70.000,00'])
        ->assertTableColumnSummarySet('amount', 'net', 480_000_000)
        ->set('activeTab', 'opex')
        ->assertCountTableRecords(4)
        ->assertTableColumnSummarySet('amount', 'net', -320_000_000)
        ->set('activeTab', 'semua')
        ->set('tableGrouping', 'project_id')
        ->assertSee('Tanpa proyek')
        ->assertSee('Gudang')
        ->set('tableGrouping', 'type')
        ->assertOk();
});

it('records a salary per person', function () {
    livewire(ManageCashEntries::class)
        ->mountAction('create')
        ->setActionData(['type' => 'gaji'])
        ->assertActionDataSet(['description' => 'Gaji ' . company_today()->locale('id')->translatedFormat('F Y')])
        ->assertSee('Nama karyawan')
        ->assertDontSee('Ambil dari PO')
        ->setActionData(['amount' => '4.500.000', 'category' => 'Gaji pokok'])
        ->callMountedAction()
        ->assertHasActionErrors(['paid_to' => 'required'])
        ->setActionData(['paid_to' => 'Budi'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(CashEntry::sole())->type->toBe(CashType::Salary)->paid_to->toBe('Budi')->amount->toBe(450_000_000)->is_paid->toBeTrue();
});

it('counts a reimbursement only after it is paid back', function () {
    livewire(ManageCashEntries::class)
        ->callAction('create', ['type' => 'reimburse', 'description' => 'Tol', 'amount' => '50.000', 'date' => company_today()->startOfMonth()->toDateString(), 'category' => 'Transportasi', 'paid_to' => 'Budi'])
        ->assertHasNoActionErrors();

    $entry = CashEntry::sole();
    expect($entry->is_paid)->toBeFalse();

    livewire(ManageCashEntries::class)
        ->assertTableColumnSummarySet('amount', 'net', 0)
        ->callTableAction('markAsPaid', $entry)
        ->assertTableColumnSummarySet('amount', 'net', -5_000_000)
        ->assertTableActionHidden('markAsPaid', $entry->fresh());

    expect($entry->fresh()->date->toDateString())->toBe(company_today()->toDateString());
});

it('drops fields that no longer fit after the type changes', function () {
    $order = PurchaseOrder::create(['date' => today(), 'status' => 'sent', 'currency_code' => 'IDR']);
    $entry = cashEntry(['purchase_order_id' => $order->id]);
    $entry->update(['type' => 'gaji']);

    expect($entry->fresh()->purchase_order_id)->toBeNull();
});

it('hides purchase orders and deletion from an cash-only editor', function () {
    $entry = cashEntry();
    $user = app(TeamService::class)->addMember($this->testUser, $this->testCompany->fresh(), [
        'name' => 'Kasir', 'email' => 'kasir@example.com', 'password' => 'rahasia-123', 'role' => 'editor', 'apps' => ['biaya'],
    ]);
    $this->actingAs($user->fresh());

    livewire(ManageCashEntries::class)
        ->assertTableActionHidden('delete', $entry)
        ->mountAction('create')
        ->assertDontSee('Ambil dari PO');
});
