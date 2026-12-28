<?php

use App\Filament\Company\Clusters\Settings\Pages\CompanyProfile;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages\ViewDeliveryNote;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages\EditPurchaseOrder;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages\ListPurchaseOrders;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use App\Filament\Company\Resources\Sales\ClientResource\Pages\ListClients;
use App\Filament\Company\Resources\Sales\EstimateResource\Pages\CreateEstimate;
use App\Filament\Company\Resources\Sales\EstimateResource\Pages\EditEstimate;
use App\Filament\Company\Resources\Sales\EstimateResource\Pages\ViewEstimate;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Models\Common\Vendor;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Services\CompanySettingsService;
use App\Services\Rochi\Letter;
use App\Services\Rochi\LetterEditor;
use App\Services\Rochi\LetterText;
use App\Services\Rochi\PartyImporter;
use App\Services\Rochi\QuotationTax;
use App\Services\Rochi\UnreadableSheet;
use App\Utilities\Currency\CurrencyAccessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

use function Pest\Livewire\livewire;

afterEach(fn () => CompanySettingsService::invalidateSettings($this->testCompany->id));

function quotationToEdit(array $attributes = []): Estimate
{
    if (CurrencyAccessor::getDefaultCurrency() !== 'IDR') {
        useRupiah(auth()->user()->currentCompany);
    }

    $client = Client::createWithRelations(['name' => 'PT Klien Uji', 'currency_code' => 'IDR', 'billingAddress' => ['address_line_1' => 'Jl. Uji 1', 'city' => 'Kota Surabaya', 'country_code' => 'ID']]);
    $estimate = Estimate::create([
        'client_id' => $client->id, 'estimate_number' => '001/SPH/RHOCI/XII/2026', 'subject' => LetterText::SUBJECT, 'date' => '2026-12-01', 'expiration_date' => '2026-12-15',
        'status' => 'draft', 'currency_code' => 'IDR', 'discount_method' => 'per_document', 'delivery_terms' => LetterText::NOTES['delivery_terms'][0], ...$attributes,
    ]);
    $estimate->lineItems()->make(['name' => 'Pompa', 'description' => 'Tipe A', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => 10_000_000_00, 'line_number' => 1])->save();

    return $estimate->fresh();
}

function saveLetter(Letter $letter, array $changes, ?array $rows = null)
{
    return test()->postJson(route('rochi.print.update', ['type' => $letter->type, 'id' => $letter->record->id]), [
        'hash' => $letter->hash(),
        'changes' => array_map(static fn (string $key, ?string $value) => compact('key', 'value'), array_keys($changes), $changes),
        'rows' => $rows,
    ]);
}

function excelFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    array_walk($rows, static fn (array $row) => $writer->addRow(Row::fromValues($row)));
    $writer->close();

    return $path;
}

it('prints the wording of the RHOCI V.1 template', function () {
    $this->testCompany->profile->update(['email' => 'surat@contoh.test', 'facebook' => 'Halaman Uji', 'offices' => "Kantor utama: Jl. Satu\nKantor cabang: Jl. Dua"]);

    $this->get(route('rochi.print.quotation', quotationToEdit()->id))->assertOk()->assertSeeInOrder([
        'Main Office:', 'Branch Office:', 'Facebook:', 'Nomor', 'Lampiran', 'Surat Penawaran Harga Barang / Jasa (Quotation)', 'Kepada Yth.', 'di Tempat',
        'Menindaklanjuti permintaan penawaran / kebutuhan proyek dari <strong>PT Klien Uji</strong>, bersama ini', 'Harga Satuan (Rp)', 'Total Harga (Rp)', '10.000.000', 'GRAND TOTAL',
        'berlaku selama 14 hari kalender', '(Franco Surabaya)', 'email <strong class="email">surat@contoh.test</strong>', 'Hormat kami,',
    ], false)->assertDontSee('Rp10');
});

it('saves what was typed in the letter and recalculates the total', function () {
    $estimate = quotationToEdit();
    $letter = Letter::quotation($estimate);
    $letter->markAsChecked();

    $this->get(route('rochi.print.quotation', ['id' => $estimate->id, 'ubah' => 1]))->assertOk()->assertSee('data-edit="item.0.price"', false)->assertSee('Tambah baris');

    saveLetter($letter, [
        'party' => 'PT Klien Uji Tbk', 'attachment' => 'Brosur', 'attention' => 'Bapak Uji', 'date' => '2026-12-05',
        'validity' => 'Penawaran ini berlaku 30 hari saja.', 'warranty' => 'Garansi 2 tahun.',
        'item.0.name' => 'Pompa besar', 'item.0.detail' => "Tipe B\n3 phase", 'item.0.quantity' => '1,5', 'item.0.price' => '20.000.000',
        'text.opening' => 'Untuk PT Klien Uji, ini harga kami.', 'sign.quotation_name' => 'Nama Lain',
    ])->assertOk();

    $estimate = $estimate->fresh();
    $line = $estimate->lineItems->sole();

    expect($estimate->client->name)->toBe('PT Klien Uji')
        ->and($estimate->expiration_date->toDateString())->toBe('2027-01-04')
        ->and([$line->name, $line->description, (float) $line->quantity])->toBe(['Pompa besar', "Tipe B\n3 phase", 1.5])
        ->and([(int) $estimate->subtotal, (int) $estimate->total])->toBe([30_000_000_00, 30_000_000_00])
        ->and($estimate->letter['texts']['opening'])->toBe('Untuk {klien}, ini harga kami.')
        ->and(Letter::quotation($estimate)->isChecked())->toBeFalse();

    $this->get(route('rochi.print.quotation', $estimate->id))
        ->assertSee(['PT Klien Uji Tbk', 'Brosur', 'Bapak Uji', 'berlaku 30 hari saja', 'Garansi 2 tahun.', '30.000.000', 'Nama Lain'])
        ->assertSee('Untuk <strong>PT Klien Uji Tbk</strong>, ini harga kami.', false);
});

it('keeps the discount and PPN right after a price is changed in the letter', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id]);
    $page = livewire(CreateEstimate::class)->set('data.client_id', $client->id)->set('data.discount_method', 'per_document');
    $row = array_key_first($page->get('data.lineItems'));
    $page->set("data.lineItems.{$row}.name", 'Pompa')->set("data.lineItems.{$row}.unit_price", '100.00')
        ->set('data.discount_computation', 'percentage')->set('data.discount_rate', '10')
        ->call('create')->assertHasNoFormErrors();

    saveLetter(Letter::quotation(Estimate::sole()), ['item.0.price' => '200'])->assertOk();

    $estimate = Estimate::sole();
    expect([(int) $estimate->subtotal, (int) $estimate->discount_total, (int) $estimate->tax_total, (int) $estimate->total])->toBe([200_00, 20_00, 19_80, 199_80]);
});

it('rejects wrong values without saving anything', function () {
    $estimate = quotationToEdit();
    quotationToEdit(['estimate_number' => '002/SPH/RHOCI/XII/2026']);

    saveLetter(Letter::quotation($estimate), ['number' => '002/SPH/RHOCI/XII/2026', 'subject' => '', 'item.0.price' => 'gratis', 'item.0.name' => '', 'warranty' => 'Baru'])
        ->assertUnprocessable()->assertJsonValidationErrorFor('number')->assertJsonValidationErrorFor('subject')
        ->assertJsonPath('errors', static fn (array $errors) => array_key_exists('item.0.price', $errors) && array_key_exists('item.0.name', $errors));

    expect($estimate->fresh()->warranty)->toBeNull();

    saveLetter(Letter::quotation($estimate->fresh()), ['total' => '1'])->assertStatus(422);
    $this->postJson(route('rochi.print.update', ['type' => 'penawaran', 'id' => $estimate->id]), ['hash' => 'lama', 'changes' => [['key' => 'warranty', 'value' => 'x']]])->assertStatus(409);
});

it('escapes what is typed in the letter', function () {
    $estimate = quotationToEdit();
    saveLetter(Letter::quotation($estimate), ['text.closing' => '<script>alert(1)</script>', 'party' => '<b>PT</b>'])->assertOk();

    foreach ([[], ['ubah' => 1]] as $query) {
        $this->get(route('rochi.print.quotation', ['id' => $estimate->id, ...$query]))->assertDontSee('<script>alert(1)', false)->assertDontSee('<b>PT</b>', false);
    }
});

it('edits a draft PO in the letter but locks it once sent', function () {
    $order = PurchaseOrder::create(['vendor_id' => Vendor::factory()->create(['company_id' => $this->testCompany->id])->id, 'date' => '2026-12-01', 'currency_code' => 'IDR', 'tax_rate' => 11, 'discount_total' => 100_000_00]);
    $order->items()->create(['description' => 'Kabel', 'quantity' => 1, 'unit_price' => 1_000_000_00, 'sort' => 1]);
    $order->recalculateTotals();

    saveLetter(Letter::purchaseOrder($order->fresh()), ['item.0.detail' => 'NYY 3x2,5', 'item.0.quantity' => '2', 'text.term_1' => 'Aturan sendiri.', 'sign.po_approver_title' => 'Manajer'])->assertOk();

    expect($order->fresh()->total)->toBe(2_109_000_00);
    $this->get(route('rochi.print.purchase-order', $order->id))->assertSeeInOrder(['Kabel', 'NYY 3x2,5', 'Diskon', '100.000', 'PPN 11%', 'GRAND TOTAL (IDR)', '2.109.000', 'Aturan sendiri.', 'Manajer']);

    $order->fresh()->markAsSent();
    saveLetter(Letter::purchaseOrder($order->fresh()), ['notes' => 'x'])->assertForbidden();
    $this->get(route('rochi.print.purchase-order', ['id' => $order->id, 'ubah' => 1]))->assertDontSee('data-edit', false)->assertSee('Terkirim');
});

it('edits a delivery note in the letter', function () {
    $note = DeliveryNote::create(['date' => '2026-12-01', 'address' => 'Lama']);
    $note->items()->create(['description' => 'Lampu', 'quantity' => 1, 'sort' => 1]);

    saveLetter(Letter::deliveryNote($note->fresh()), ['address' => "Gudang B\nSurabaya", 'item.0.condition' => 'Baru', 'driver' => 'Sopir Uji'])->assertOk();

    expect($note->fresh()->only(['address', 'driver_name']))->toBe(['address' => "Gudang B\nSurabaya", 'driver_name' => 'Sopir Uji'])
        ->and($note->items()->sole()->condition)->toBe('Baru');
});

it('does not let another company edit the letter', function () {
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    $order = PurchaseOrder::create(['company_id' => $other->id, 'date' => today(), 'currency_code' => 'IDR']);

    $this->postJson(route('rochi.print.update', ['type' => 'po', 'id' => $order->id]), ['hash' => 'x', 'changes' => []])->assertNotFound();
});

it('reads numbers written the Indonesian way', function (string $text, ?float $number) {
    expect(LetterEditor::parseNumber($text))->toBe($number);
})->with([['10.000.000', 10_000_000.0], ['Rp 1.500', 1500.0], ['1,5', 1.5], ['1.5', 1.5], ['10,000,000', 10_000_000.0], ['2', 2.0], ['1.000,25', 1000.25], ['-1', null], ['dua', null], ['', null]]);

it('moves to the next number when the suggested one was taken meanwhile', function () {
    $vendor = Vendor::factory()->create(['company_id' => $this->testCompany->id]);
    $page = livewire(CreatePurchaseOrder::class);
    $first = $page->get('data.number');
    $items = array_key_first($page->get('data.items'));
    PurchaseOrder::create(['number' => $first, 'date' => today(), 'currency_code' => 'IDR']);

    $page->set('data.vendor_id', $vendor->id)->set("data.items.{$items}.description", 'Kabel')->call('create')->assertHasNoFormErrors();

    expect(PurchaseOrder::latest('id')->first()->number)->toStartWith('002/PO/');

    $page = livewire(CreatePurchaseOrder::class);
    $items = array_key_first($page->get('data.items'));
    $page->set('data.number', $first)->set('data.vendor_id', $vendor->id)->set("data.items.{$items}.description", 'Kabel')->call('create')->assertHasFormErrors(['number' => 'unique']);
});

it('shows which numbers are drafts and which are sent', function () {
    $draft = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);
    $sent = PurchaseOrder::create(['date' => today(), 'currency_code' => 'IDR']);
    $sent->markAsSent();

    livewire(ListPurchaseOrders::class)->set('activeTab', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$sent])
        ->set('activeTab', 'sent')->assertCanSeeTableRecords([$sent])->assertCanNotSeeTableRecords([$draft]);

    livewire(CreatePurchaseOrder::class)->mountFormComponentAction('number', 'showNumbers')->assertSee([$draft->number, $sent->number, 'Terkirim', 'Draf']);
});

it('locks the quotation number after it is sent', function () {
    $estimate = quotationToEdit(['last_sent_at' => now(), 'approved_at' => now(), 'status' => 'sent']);

    livewire(EditEstimate::class, ['record' => $estimate->id])->assertFormFieldIsDisabled('estimate_number')->fillForm(['warranty' => 'Baru'])->call('save')->assertHasNoFormErrors();
    expect($estimate->fresh()->only(['estimate_number', 'warranty']))->toBe(['estimate_number' => '001/SPH/RHOCI/XII/2026', 'warranty' => 'Baru']);

    saveLetter(Letter::quotation($estimate->fresh()), ['number' => '9'])->assertUnprocessable();
});

it('edits a saved client from the dropdown', function () {
    $estimate = quotationToEdit();

    livewire(EditEstimate::class, ['record' => $estimate->id])
        ->mountFormComponentAction('client_id', 'editOption')
        ->assertFormComponentActionDataSet(['name' => 'PT Klien Uji', 'billingAddress' => ['address_line_1' => 'Jl. Uji 1']])
        ->setFormComponentActionData(['name' => 'PT Klien Baru', 'billingAddress' => ['address_line_1' => 'Jl. Baru 2']])
        ->callMountedFormComponentAction()
        ->assertHasNoFormComponentActionErrors();

    expect($estimate->client->fresh()->name)->toBe('PT Klien Baru')
        ->and($estimate->client->billingAddress()->sole()->address_line_1)->toBe('Jl. Baru 2');
});

it('fills each row from the catalog and keeps its own text', function () {
    $offering = Offering::factory()->for($this->testCompany)->create(['name' => 'Kamera', 'description' => 'Kamera 5 MP', 'sellable' => true, 'unit' => 'unit', 'price' => 100_00]);
    $page = livewire(CreateEstimate::class)->set('data.client_id', Client::factory()->create(['company_id' => $this->testCompany->id])->id);
    $row = array_key_first($page->get('data.lineItems'));

    $page->set("data.lineItems.{$row}.offering_id", $offering->id)
        ->assertSet("data.lineItems.{$row}.name", 'Kamera')->assertSet("data.lineItems.{$row}.description", 'Kamera 5 MP')
        ->set("data.lineItems.{$row}.name", 'Kamera khusus lini 2')
        ->call('create')->assertHasNoFormErrors();

    expect(Estimate::sole()->lineItems->sole()->name)->toBe('Kamera khusus lini 2')->and($offering->fresh()->name)->toBe('Kamera');
});

it('keeps letter changes when the form is saved, and drops the old client name with the old client', function () {
    $estimate = quotationToEdit(['letter' => ['party' => 'PT Nama Khusus', 'texts' => ['greeting' => 'Halo,']]]);

    livewire(EditEstimate::class, ['record' => $estimate->id])->fillForm(['warranty' => 'x'])->call('save')->assertHasNoFormErrors();
    expect($estimate->fresh()->letter)->toMatchArray(['party' => 'PT Nama Khusus', 'texts' => ['greeting' => 'Halo,']]);

    $other = Client::factory()->create(['company_id' => $this->testCompany->id]);
    livewire(EditEstimate::class, ['record' => $estimate->id])->fillForm(['client_id' => $other->id])->call('save')->assertHasNoFormErrors();
    expect($estimate->fresh()->letter)->not->toHaveKey('party')->toHaveKey('texts');
});

it('splits the name and specification of older rows', function () {
    $estimate = quotationToEdit();
    $estimate->lineItems()->update(['name' => null, 'description' => "Panel\n380 V"]);

    livewire(EditEstimate::class, ['record' => $estimate->id])->call('save')->assertHasNoFormErrors();
    expect($estimate->lineItems()->sole()->only(['name', 'description']))->toBe(['name' => 'Panel', 'description' => '380 V']);
});

it('offers ready sentences and remembers new ones', function () {
    livewire(CreateEstimate::class)
        ->assertSet('data.warranty', LetterText::NOTES['warranty'][0])
        ->assertSet('data.expiration_date', static fn (string $date) => str_starts_with($date, company_today()->addDays(14)->toDateString()))
        ->set('data.validity_days', 30)
        ->assertSet('data.expiration_date', static fn (string $date) => str_starts_with($date, company_today()->addDays(30)->toDateString()))
        ->set('data.warranty_choice', LetterText::NOTES['warranty'][1])
        ->assertSet('data.warranty', LetterText::NOTES['warranty'][1])
        ->set('data.warranty', 'Garansi 3 bulan.')
        ->callFormComponentAction('warranty', 'save_warranty');

    auth()->user()->currentCompany->unsetRelation('profile');
    expect(LetterText::noteChoices('warranty'))->toBe([...LetterText::NOTES['warranty'], 'Garansi 3 bulan.']);
});

it('puts the signature image only above its owner and only when asked', function () {
    Storage::fake('local');
    $path = UploadedFile::fake()->image('ttd.png', 40, 20)->store('signatures', 'local');
    $this->testCompany->profile->update(['letter' => ['quotation_name' => 'Pak Uji', 'signature_name' => 'Pak Uji', 'signature_image' => $path]]);
    $estimate = quotationToEdit();
    $url = route('rochi.print.quotation', $estimate->id);

    $this->get($url)->assertDontSee('data:image/png', false);
    $estimate->update(['letter' => ['with_signature' => true]]);
    $this->get($url)->assertSee('data:image/png;base64', false);
    $estimate->update(['letter' => ['with_signature' => true, 'quotation_name' => 'Orang Lain']]);
    $this->get($url)->assertDontSee('data:image/png', false);
});

it('imports companies from Excel and updates the ones already saved', function () {
    Client::createWithRelations(['name' => 'PT. Lama Jaya', 'currency_code' => 'IDR', 'primaryContact' => ['first_name' => 'Ibu Tetap', 'last_name' => null, 'email' => 'tetap@contoh.test'], 'billingAddress' => ['address_line_1' => 'Jl. Lama', 'city' => 'Malang', 'country_code' => 'ID']]);
    $path = excelFile([['Daftar Klien'], ['No', 'Nama Perusahaan', 'Alamat', 'Kota', 'PIC', 'No. HP'], [1, 'PT Baru Makmur', 'Jl. Baru', 'Gresik', 'Pak Baru', 81234567890], [2, 'pt lama jaya', 'Jl. Pindah', '', '', ''], [3, '', 'Jl. Tanpa Nama', '', '', '']]);

    $result = app(PartyImporter::class)->import($path, 'xlsx', Client::class);
    $new = Client::where('name', 'PT Baru Makmur')->sole();
    $old = Client::where('name', 'PT. Lama Jaya')->sole();

    expect($result)->toMatchArray(['created' => 1, 'updated' => 1])->and($result['skipped'])->toHaveCount(1)
        ->and($new->billingAddress->city)->toBe('Gresik')->and($new->primaryContact->first_available_phone)->toBe('81234567890')
        ->and($old->billingAddress->only(['address_line_1', 'city']))->toBe(['address_line_1' => 'Jl. Pindah', 'city' => 'Malang'])
        ->and($old->primaryContact->email)->toBe('tetap@contoh.test');

    app(PartyImporter::class)->import($path, 'xlsx', Vendor::class);
    expect(Vendor::where('name', 'PT Baru Makmur')->sole()->address->address_line_1)->toBe('Jl. Baru');

    livewire(ListClients::class)->callAction('importParties', ['file' => UploadedFile::fake()->createWithContent('pt.xlsx', file_get_contents($path))])->assertHasNoActionErrors();
    expect(Client::count())->toBe(2);
});

it('explains why an Excel file cannot be imported', function () {
    app(PartyImporter::class)->import(excelFile([['Tanggal', 'Jumlah'], ['1', '2']]), 'xlsx', Client::class);
})->throws(UnreadableSheet::class, 'Kolom nama PT tidak ditemukan');

it('saves a PO with its own signatory and specification', function () {
    $order = PurchaseOrder::create(['vendor_id' => Vendor::factory()->create(['company_id' => $this->testCompany->id])->id, 'date' => today(), 'currency_code' => 'IDR']);
    $order->items()->create(['description' => 'Kabel', 'quantity' => 1, 'unit_price' => 100, 'sort' => 1]);
    $page = livewire(EditPurchaseOrder::class, ['record' => $order->id]);
    $row = array_key_first($page->get('data.items'));

    $page->set("data.items.{$row}.specification", 'Tembaga')->set('data.letter.po_maker_name', 'Pembuat Lain')->call('save')->assertHasNoFormErrors();

    expect($order->items()->sole()->specification)->toBe('Tembaga')->and(Letter::purchaseOrder($order->fresh())->signatory('po_maker')['name'])->toBe('Pembuat Lain');
});

it('keeps other letter settings when the company profile is saved', function () {
    $this->testCompany->profile->update(['letter' => ['footer' => 'Lama', 'isian_lain' => 'tetap']]);

    livewire(CompanyProfile::class)
        ->set('data.letter.footer', 'Baru')
        ->set('data.letter.note_presets.warranty', "Garansi 1 bulan.\nGaransi 2 bulan.")
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->testCompany->profile->fresh()->letter)->toMatchArray(['footer' => 'Baru', 'isian_lain' => 'tetap'])
        ->note_presets->warranty->toBe("Garansi 1 bulan.\nGaransi 2 bulan.");
});

it('sends guests from the letter to the login page', function () {
    auth()->logout();

    $this->get(route('rochi.print.quotation', 1))->assertRedirect(route('filament.company.auth.login'));
});

it('adds, moves, and deletes rows in the letter with the same PPN', function () {
    $estimate = quotationToEdit();
    $line = $estimate->lineItems()->first();
    $line->adjustments()->sync(QuotationTax::ids());

    saveLetter(Letter::quotation($estimate->fresh()), ['item.n1.name' => 'Panel', 'item.n1.detail' => "Merek A\n220 V", 'item.n1.quantity' => '2', 'item.n1.unit' => 'set', 'item.n1.price' => '5.000.000', 'item.n2.quantity' => '1', 'item.n2.name' => ''], ['n1', '0', 'n2'])->assertOk();

    $letter = Letter::quotation($estimate->fresh());
    expect(array_column($letter->items, 'name'))->toBe(['Panel', 'Pompa'])
        ->and($letter->items[0])->toMatchArray(['detail' => "Merek A\n220 V", 'quantity' => '2', 'unit' => 'set', 'total' => '10.000.000'])
        ->and(array_column($letter->totals, 'value'))->toBe(['20.000.000', '2.200.000', '22.200.000']);

    saveLetter($letter, [], ['1'])->assertOk();
    expect($estimate->lineItems()->pluck('id')->all())->toBe([$line->id])
        ->and($estimate->fresh()->getRawOriginal('total'))->toEqual(11_100_000_00);
});

it('rejects a letter without rows, unknown rows, and new rows without a name', function () {
    $letter = Letter::quotation(quotationToEdit());

    saveLetter($letter, [], [])->assertUnprocessable()->assertJsonValidationErrors('rows');
    saveLetter($letter, [], ['0', '7'])->assertStatus(422);
    saveLetter($letter, ['item.n1.price' => '100'], ['0', 'n1'])->assertUnprocessable()->assertJsonPath('errors', ['item.n1.name' => ['Nama barang baris 2 wajib diisi.']]);
    expect($letter->record->lineItems()->count())->toBe(1);
});

it('adds rows to a PO and a delivery note', function () {
    $order = PurchaseOrder::create(['number' => 'PO-BARIS', 'date' => '2026-12-01', 'tax_rate' => 11, 'currency_code' => 'IDR']);
    $order->items()->create(['description' => 'Kabel', 'quantity' => 1, 'unit_price' => 100_000_00, 'sort' => 1]);
    $order->recalculateTotals();
    $note = DeliveryNote::create(['number' => 'SJ-BARIS', 'date' => '2026-12-01']);
    $note->items()->create(['description' => 'Kabel', 'quantity' => 1, 'sort' => 1]);

    saveLetter(Letter::purchaseOrder($order->fresh()), ['item.n1.name' => 'Relay', 'item.n1.price' => '50.000'], ['0', 'n1'])->assertOk();
    saveLetter(Letter::deliveryNote($note->fresh()), ['item.n1.name' => 'Relay', 'item.n1.condition' => 'Baru'], ['n1'])->assertOk();

    expect($order->fresh()->total)->toEqual(166_500_00)
        ->and($note->items()->pluck('condition', 'description')->all())->toBe(['Relay' => 'Baru']);
});

it('edits the letterhead, headings, and labels of one letter only', function () {
    $this->testCompany->profile->update(['email' => 'surat@contoh.test', 'offices' => 'Kantor utama: Jl. Satu']);
    $estimate = quotationToEdit();
    $other = $estimate->replicate()->fill(['estimate_number' => '002/SPH/RHOCI/XII/2026']);
    $other->save();
    $estimate->lineItems()->first()->adjustments()->sync(QuotationTax::ids());
    saveLetter(Letter::quotation($estimate->fresh()), ['item.0.price' => '1.000.000'])->assertOk();

    saveLetter(Letter::quotation($estimate->fresh()), [
        'text.head_name' => 'KOP KHUSUS', 'text.head_office_0' => 'Jl. Khusus 9', 'text.tag_subject' => 'Hal', 'text.total_tax' => 'Pajak PPN 11%', 'text.foot_name' => '', 'text.sign_company' => 'DIVISI UJI',
    ])->assertOk();

    expect($estimate->fresh()->letter['texts']['total_tax'])->toBe('Pajak PPN {ppn}');
    $this->get(route('rochi.print.quotation', $estimate->id))->assertSeeInOrder(['KOP KHUSUS', 'Main Office:', 'Jl. Khusus 9', 'surat@contoh.test', 'Hal', 'Pajak PPN 11%', 'DIVISI UJI'])->assertDontSee('Perihal</dt>', false);
    $this->get(route('rochi.print.quotation', $other->id))->assertSee('Jl. Satu')->assertDontSee('KOP KHUSUS');
});

it('opens the letter ready to type on the view pages until it is sent', function () {
    $estimate = quotationToEdit();
    $order = PurchaseOrder::create(['number' => 'PO-LIHAT', 'date' => '2026-12-01', 'currency_code' => 'IDR']);
    $url = route('rochi.print.purchase-order', ['id' => $order->id, 'pratinjau' => 1, 'ubah' => 1]);

    livewire(ViewEstimate::class, ['record' => $estimate->id])->assertSeeHtml('cetak/penawaran/' . $estimate->id);
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSeeHtml(e($url));
    livewire(ViewDeliveryNote::class, ['record' => DeliveryNote::create(['number' => 'SJ-LIHAT', 'date' => '2026-12-01'])->id])->assertSeeHtml('cetak/surat-jalan/');

    $this->get($url)->assertSee('data-edit=', false)->assertSee('Layar penuh');
    $order->markAsSent();
    $this->get($url)->assertOk()->assertDontSee('data-edit=', false);
});

it('deletes a catalog item from the dropdown without touching the letters', function () {
    $estimate = quotationToEdit();
    $offering = Offering::factory()->for($this->testCompany)->create(['name' => 'Jasa instalasi', 'sellable' => true]);
    $estimate->lineItems()->first()->update(['offering_id' => $offering->id]);
    $older = $estimate->lineItems()->make(['offering_id' => $offering->id, 'description' => 'Tiga hari kerja', 'quantity' => 1, 'unit_price' => 100_00, 'line_number' => 2]);
    $older->save();

    $page = livewire(EditEstimate::class, ['record' => $estimate->id]);
    $key = array_key_first($page->get('data.lineItems'));

    $page->callFormComponentAction("lineItems.{$key}.offering_id", 'deleteOffering')
        ->assertHasNoFormComponentActionErrors()
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Offering::find($offering->id))->toBeNull()
        ->and(array_column(Letter::quotation($estimate->fresh())->items, 'detail', 'name'))->toBe(['Pompa' => 'Tipe A', 'Jasa instalasi' => 'Tiga hari kerja']);
});

it('saves a service typed by hand without the catalog', function () {
    $order = PurchaseOrder::create(['number' => 'PO-JASA', 'date' => '2026-12-01', 'currency_code' => 'IDR', 'vendor_id' => Vendor::factory()->for($this->testCompany)->create()->id]);

    livewire(EditPurchaseOrder::class, ['record' => $order->id])
        ->set('data.items', ['a' => ['offering_id' => null, 'description' => 'Jasa kalibrasi', 'quantity' => 1, 'unit' => 'paket', 'unit_price' => '500.000']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($order->items()->sole())->description->toBe('Jasa kalibrasi')->offering_id->toBeNull();
});
