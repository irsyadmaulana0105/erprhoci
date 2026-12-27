<?php

use App\Filament\Company\Resources\Rochi\DeliveryNoteResource\Pages\CreateDeliveryNote;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use App\Filament\Company\Resources\Sales\EstimateResource\Pages\CreateEstimate;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use App\Models\Common\Vendor;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\PurchaseOrder;
use App\Services\CompanySettingsService;
use App\Services\Rochi\QuotationTax;
use App\Services\Rochi\Reader\Amount;
use App\Services\Rochi\Reader\DocumentReader;
use App\Services\Rochi\Reader\ScannedText;
use App\Services\Rochi\Reader\TextExtractor;
use App\Services\Rochi\Reader\UnreadableDocument;
use Illuminate\Http\UploadedFile;

use function Pest\Livewire\livewire;

const OWN_DETAILS = ['RHOCI Company', 'PT. Omega Engineering Indonesia', 'rhocicompany@gmail.com', '+62 851-1742-0071'];

const CHAT = <<<'TXT'
    [27/12/26 09.15] Bu Rina: selamat pagi, minta penawaran ya
    [27/12/26 09.16] Bu Rina: PT Contoh Klien Makmur
    Up: Ibu Rina
    1. Servo motor 750 W 2 unit
    2. Kabel power 3x2,5 50 meter @ 18.500
    - Panel kontrol IP65, 1 set 7,25jt
    dikirim dalam 7 hari ya
    TXT;

function sampleFile(string $name): string
{
    return base_path("tests/Fixtures/rochi/{$name}");
}

function readFileSample(string $name)
{
    return app(DocumentReader::class)->read(app(TextExtractor::class)->fromFile(sampleFile($name)), OWN_DETAILS);
}

function expectSampleOrder($result): void
{
    expect($result->value('party'))->toBe('PT CONTOH KLIEN MAKMUR')
        ->and($result->value('number'))->toBe('4500012345')
        ->and($result->value('contact'))->toBeNull()
        ->and($result->value('due_date'))->toBe('2027-01-30')
        ->and($result->value('tax_rate'))->toBe('11')
        ->and(array_column($result->items, 'quantity'))->toBe([2.0, 1.0, 50.0])
        ->and(array_column($result->items, 'unit'))->toBe(['unit', 'set', 'meter'])
        ->and(array_column($result->items, 'unit_price'))->toBe([4_500_000.0, 7_250_000.0, 18_500.0])
        ->and($result->items[0]['description'])->toBe('Servo motor 750 W lengkap dengan driver dan kabel encoder sepanjang 3 meter');
}

function useRupiah($company): void
{
    $company->currencies()->update(['enabled' => false]);
    $company->currencies()->updateOrCreate(['code' => 'IDR'], ['name' => 'Rupiah', 'rate' => 1, 'precision' => 2, 'symbol' => 'Rp', 'symbol_first' => true, 'decimal_mark' => ',', 'thousands_separator' => '.', 'enabled' => true]);
    CompanySettingsService::invalidateSettings($company->id);
}

afterEach(fn () => CompanySettingsService::invalidateSettings($this->testCompany->id));

it('reads a table from a PDF with text', function () {
    $result = readFileSample('po-teks.pdf');

    expectSampleOrder($result);
    expect($result->warnings)->toBe([])->and(array_column($result->items, 'code'))->toBe(['MTR-750', 'PNL-01', 'KBL-3X']);
});

it('reads the same table from a scan', function () {
    $result = readFileSample('po-scan.pdf');

    expectSampleOrder($result);
    expect($result->warnings[0])->toContain('dibaca dari gambar');
})->skip(fn () => ! TextExtractor::tesseract(), 'Tesseract belum terpasang');

it('explains what is missing when a scan cannot be read', function () {
    config(['portal.reader.tesseract' => '/tidak/ada']);

    app(TextExtractor::class)->fromFile(sampleFile('po-scan.pdf'));
})->throws(UnreadableDocument::class, 'Tesseract');

it('reads items from a chat and ignores ordinary sentences', function () {
    $result = app(DocumentReader::class)->read(new ScannedText(CHAT), OWN_DETAILS);

    expect($result->value('party'))->toBe('PT Contoh Klien Makmur')
        ->and($result->value('contact'))->toBe('Ibu Rina')
        ->and(array_column($result->items, 'description'))->toBe(['Servo motor 750 W', 'Kabel power 3x2,5', 'Panel kontrol IP65'])
        ->and(array_column($result->items, 'unit_price'))->toBe([null, 18_500.0, 7_250_000.0]);
});

it('warns when the items do not add up to the stated total', function () {
    $result = app(DocumentReader::class)->read(new ScannedText("PT Uji Coba\n1. Pompa 2 unit 1.000.000\nTotal: Rp 3.000.000"));

    expect($result->warnings)->toHaveCount(1)->and($result->warnings[0])->toContain('tidak sama dengan total');
});

it('reads Indonesian and English numbers', function (string $text, ?float $expected) {
    expect(Amount::parse($text))->toBe($expected);
})->with([
    ['Rp 1.250.000,50', 1_250_000.5], ['Rp20,000,000', 20_000_000.0], ['18.500', 18_500.0], ['7,25jt', 7_250_000.0],
    ['2,5', 2.5], ['Rp 5.000.000,-', 5_000_000.0], ['47 475.000', null], ['1l0', null],
]);

it('fills a purchase order from an uploaded file and saves it', function () {
    useRupiah($this->testCompany);
    $vendor = Vendor::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'PT. Contoh Klien Makmur']);

    livewire(CreatePurchaseOrder::class)
        ->callAction('fillFromDocument', ['file' => UploadedFile::fake()->createWithContent('penawaran.pdf', file_get_contents(sampleFile('po-teks.pdf')))])
        ->assertHasNoActionErrors()
        ->assertSet('newParty', null)
        ->assertSee('Hasil baca dari penawaran.pdf')
        ->call('create')
        ->assertHasNoFormErrors();

    $order = PurchaseOrder::sole();

    expect($order->vendor_id)->toBe($vendor->id)
        ->and($order->quote_reference)->toBe('4500012345')
        ->and($order->items->pluck('code')->all())->toBe(['MTR-750', 'PNL-01', 'KBL-3X'])
        ->and($order->subtotal)->toBe(17_175_000_00)
        ->and($order->total)->toBe(19_064_250_00);
});

it('keeps what was typed unless told to overwrite', function () {
    livewire(CreatePurchaseOrder::class)
        ->set('data.quote_reference', 'KETIKAN SENDIRI')
        ->callAction('fillFromDocument', ['text' => "PT Lain\nNo. Penawaran: 77/A\n1. Pompa 2 unit 100.000"])
        ->assertSet('data.quote_reference', 'KETIKAN SENDIRI')
        ->callAction('fillFromDocument', ['text' => "PT Lain\nNo. Penawaran: 77/A\n1. Pompa 2 unit 100.000", 'overwrite' => true])
        ->assertSet('data.quote_reference', '77/A');
});

it('adds an unknown client only after the button is pressed, then saves a quotation without catalog items', function () {
    useRupiah($this->testCompany);

    $page = livewire(CreateEstimate::class)->callAction('fillFromDocument', ['text' => CHAT]);

    expect(Client::where('name', 'PT Contoh Klien Makmur')->exists())->toBeFalse();

    $page->assertSee('Tambahkan PT Contoh Klien Makmur')
        ->call('addPartyFromDocument')
        ->call('create')
        ->assertHasNoFormErrors();

    $estimate = Estimate::sole();

    expect($estimate->client->name)->toBe('PT Contoh Klien Makmur')
        ->and($estimate->client->primaryContact->first_name)->toBe('Ibu Rina')
        ->and($estimate->estimate_number)->toStartWith('001/SPH/RHOCI/')
        ->and($estimate->lineItems->pluck('unit')->all())->toBe(['unit', 'meter', 'set'])
        ->and((int) $estimate->total)->toBe(9_074_250_00);
});

it('fills a delivery note from a client order', function () {
    Client::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'PT Contoh Klien Makmur']);

    livewire(CreateDeliveryNote::class)
        ->callAction('fillFromDocument', ['file' => UploadedFile::fake()->createWithContent('po.pdf', file_get_contents(sampleFile('po-teks.pdf')))])
        ->set('data.recipient_name', 'Bagian gudang')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(DeliveryNote::sole())->client_po_number->toBe('4500012345')->address->toContain('Gudang 2')
        ->items->toHaveCount(3);
});

it('requires a file or text', function () {
    livewire(CreatePurchaseOrder::class)->callAction('fillFromDocument', [])->assertHasActionErrors(['text']);
});

it('does not add tax again when the prices already include it', function (string $note, string $expected) {
    livewire(CreatePurchaseOrder::class)
        ->callAction('fillFromDocument', ['text' => "PT Lain\n1. Pompa 2 unit 100.000\n{$note}"])
        ->assertSet('data.tax_rate', $expected);
})->with([
    'included' => ['Harga sudah termasuk PPN 11%', '0'],
    'not included' => ['Harga belum termasuk PPN 11%', '11'],
]);

it('reads the detailed list once when a quotation repeats it as a summary row', function () {
    $result = readFileSample('penawaran-rab.pdf');

    expect(array_column($result->items, 'description'))->toBe([
        "Sensor pemindai\nLaser 2D kelas industri, termasuk kabel daya dan kabel data",
        "Panel kontrol\nBox IP65, MCB, terminal",
    ])
        ->and($result->value('number'))->toBe('005/SPH/UJI/XII/2026')
        ->and($result->value('position'))->toBe('General Manager')
        ->and($result->value('date'))->toBe('2026-12-24')
        ->and($result->value('lead_time'))->toStartWith('60 hari kerja')
        ->and($result->value('tax_included'))->toBeNull()
        ->and($result->value('tax_note'))->toContain('Rp11.100.000')
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('Baris ringkasan "Pemindai"');
});

it('adds PPN 11% to a quotation filled from a document', function () {
    useRupiah($this->testCompany);

    livewire(CreateEstimate::class)
        ->callAction('fillFromDocument', ['file' => UploadedFile::fake()->createWithContent('q.pdf', file_get_contents(sampleFile('penawaran-rab.pdf')))])
        ->call('addPartyFromDocument')
        ->call('create')
        ->assertHasNoFormErrors();

    expect((int) Estimate::sole()->total)->toBe(11_100_000_00)
        ->and(Estimate::sole()->attention)->toBe('Bapak Contoh, General Manager');
});

it('still adds PPN when the source says it is included, and says so', function () {
    livewire(CreateEstimate::class)
        ->callAction('fillFromDocument', ['text' => "PT Lain\n1. Pompa 2 unit 100.000\nHarga sudah termasuk PPN 11%"])
        ->assertSee('tetap menambahkan PPN 11%')
        ->assertSet('data.lineItems', static fn (array $items) => array_column($items, 'salesTaxes') === [QuotationTax::ids()]);
});

it('does not mix two documents when overwriting', function () {
    $client = Client::factory()->create(['company_id' => $this->testCompany->id, 'name' => 'PT Pertama Jaya']);

    livewire(CreateEstimate::class)
        ->callAction('fillFromDocument', ['text' => "PT Pertama Jaya\nNo. PO: 11/A\nGaransi: 2 tahun\n1. Pompa 2 unit 100.000"])
        ->assertSet('data.client_id', (string) $client->id)
        ->callAction('fillFromDocument', ['text' => "PT Kedua Baru\n1. Kipas 1 unit 50.000", 'overwrite' => true])
        ->assertSet('data.client_id', null)
        ->assertSet('data.reference_number', null)
        ->assertSet('data.warranty', null);
});

it('finds the price columns by their content when a scan misspells the headings', function () {
    $words = [];

    foreach ([
        ['No', 'Spestasi', 'Vol', 'Satuan', 'Hage', 'Jumat'],
        ['1', 'Pompa', '2', 'unit', 'Rp1.500.000', 'Rp3.000.000'],
        ['2', 'Panel', '1', 'set', 'Rp7.250.000', 'Rp7.250.000'],
    ] as $row => $cells) {
        foreach ($cells as $column => $text) {
            $words[] = ['text' => $text, 'x0' => 150.0 * $column, 'x1' => 150.0 * $column + 9 * strlen($text), 'y' => 30.0 * $row, 'h' => 15.0];
        }
    }

    $items = app(DocumentReader::class)->read(ScannedText::fromWords($words, true))->items;

    expect(array_column($items, 'description'))->toBe(['Pompa', 'Panel'])
        ->and(array_column($items, 'unit_price'))->toBe([1_500_000.0, 7_250_000.0]);
});
