<?php

use App\Filament\Company\Pages\Rochi\Users;
use App\Models\User;
use App\Services\Rochi\Reader\EmployeeReader;
use App\Services\Rochi\Reader\ScannedText;
use App\Services\Rochi\Reader\TextExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Livewire\livewire;

function readEmployee(string $text): array
{
    return array_map(static fn (array $field) => $field['value'], app(EmployeeReader::class)->read(new ScannedText($text))['fields']);
}

const RINA = ['name' => 'Rina Uji', 'nik' => '3500004501000001', 'phone' => '081200000001', 'email' => 'rina@example.com'];

it('reads a reply however it is written', function (string $text) {
    expect(readEmployee($text))->toBe(RINA);
})->with([
    'template' => "Nama lengkap (sesuai KTP): Rina Uji\nNIK (16 angka di KTP): 3500004501000001\nNomor WhatsApp: 0812-0000-0001\nEmail aktif yang dibuka di HP: Rina@example.com",
    'jawaban di bawah' => "Nama lengkap (sesuai KTP):\nRina Uji\nNIK (16 angka di KTP):\n3500 0045 0100 0001\n\nNomor WhatsApp:\n+62 812-0000-0001\nEmail aktif yang dibuka di HP:\nrina@example.com",
    'tanpa label' => "Rina Uji\n3500004501000001\n081200000001\nrina@example.com",
    'salinan WhatsApp' => "[10.21, 29/12/2026] Rina: *Nama* : Rina Uji\nNIK 3500004501000001\nNo HP : 62 812 0000 0001\nemail = rina@example.com",
]);

it('finds nothing in the empty template and warns about two people', function () {
    expect(readEmployee("Nama lengkap (sesuai KTP):\nNIK (16 angka di KTP):\nNomor WhatsApp:\nEmail aktif yang dibuka di HP:"))->toBe([])
        ->and(app(EmployeeReader::class)->read(new ScannedText("a@example.com\nb@example.com"))['several'])->toBeTrue();
});

it('pairs labels and values from a tilted photo', function () {
    $word = static fn (string $text, float $x, float $y) => ['text' => $text, 'x0' => $x, 'x1' => $x + 80, 'y' => $y, 'h' => 40.0];
    $scan = ScannedText::fromWords([$word(': 3500004501000001', 400, 93), $word('NIK', 0, 110), $word(': RINA UJI', 400, 163), $word('Nama', 0, 180), $word(': ISLAM', 400, 233), $word('Agama', 0, 250)], true);
    $fields = app(EmployeeReader::class)->read($scan)['fields'];

    expect($fields['nik'])->toBe(['value' => '3500004501000001', 'sure' => false])->and($fields['name']['value'])->toBe('Rina Uji');
});

it('checks the birth date inside a NIK', function () {
    expect(EmployeeReader::looksLikeNik('3500004501000001'))->toBeTrue()
        ->and(EmployeeReader::looksLikeNik('3500009913000001'))->toBeFalse();
});

it('fills the form for review and saves only after submit', function () {
    config(['app.url' => 'https://192.168.1.10']);
    $page = livewire(Users::class)->mountAction('createUser')
        ->setActionData(['reply' => "Nama: Rina Uji\nNIK: 350000450100\nNomor WhatsApp: 081200000001\nEmail: rina@example.com\nJabatan: Drafter"])
        ->assertActionDataSet(['name' => 'Rina Uji', 'nik' => '350000450100', 'email' => 'rina@example.com', 'job_title' => 'Drafter'])
        ->assertSee('Terbaca 12 angka, seharusnya 16')->assertSee('Belum ada yang tersimpan');
    expect(User::where('email', 'rina@example.com')->exists())->toBeFalse();

    $page->setActionData(['nik' => RINA['nik'], 'apps' => ['absensi'], 'role' => 'editor'])->callMountedAction()->assertHasNoActionErrors();
    expect(User::where('email', 'rina@example.com')->sole()->phone)->toBe('6281200000001')
        ->and($page->get('issued')['message'])->toContain('Tampilkan Detail');
});

it('reads a photo, marks it for checking, and deletes the file', function () {
    $image = imagecreatetruecolor(1400, 700);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    $font = collect(['C:\Windows\Fonts\arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'])->first(fn (string $file) => is_file($file));

    foreach (['NIK : 3500004501000001', 'Nama : RINA UJI', 'Nomor HP : 081200000001', 'Email : rina@example.com'] as $i => $line) {
        imagettftext($image, 36, 0, 60, 120 + $i * 130, imagecolorallocate($image, 0, 0, 0), $font, $line);
    }

    imagepng($image, $path = tempnam(sys_get_temp_dir(), 'ktp'));

    livewire(Users::class)->mountAction('createUser')
        ->set('mountedActionsData.0.photo', [UploadedFile::fake()->createWithContent('ktp.png', file_get_contents($path))])
        ->assertActionDataSet(RINA)->assertSee('Perlu dicek');
    unlink($path);
    expect(collect(Storage::disk('tmp-for-tests')->allFiles())->filter(static fn (string $file) => str_ends_with($file, '.png')))->toBeEmpty();
})->skip(fn () => ! TextExtractor::tesseract() || ! collect(['C:\Windows\Fonts\arial.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'])->first(fn (string $file) => is_file($file)), 'Tesseract atau font belum terpasang');
