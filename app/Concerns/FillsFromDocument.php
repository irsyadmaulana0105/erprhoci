<?php

namespace App\Concerns;

use App\Models\Common\Client;
use App\Models\Common\Offering;
use App\Models\Common\Vendor;
use App\Services\Rochi\Reader\DocumentReader;
use App\Services\Rochi\Reader\ReadResult;
use App\Services\Rochi\Reader\ScannedText;
use App\Services\Rochi\Reader\TextExtractor;
use App\Services\Rochi\Reader\UnreadableDocument;
use App\Utilities\Currency\CurrencyAccessor;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Mengisi formulir dari PDF, Word, foto, catatan, atau teks chat. Tidak ada yang tersimpan sebelum pengguna menekan Buat.
 */
trait FillsFromDocument
{
    private const WORD = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** @var array{source: string, read: list<array{label: string, value: string}>, check: list<array{label: string, value: string}>, empty: list<string>, kept: list<string>, warnings: list<string>}|null */
    #[Locked]
    public ?array $readSummary = null;

    /** @var array{name: string, contact: ?string, phone: ?string, email: ?string, address: ?string}|null */
    #[Locked]
    public ?array $newParty = null;

    /**
     * @return 'client_id' | 'vendor_id'
     */
    abstract protected function partyField(): string;

    /**
     * Pasangan kolom formulir dan hasil bacaan. Baris dengan `info` hanya ditampilkan, tidak diisikan.
     *
     * @return array<string, array{label: string, value: ?string, sure: bool, default?: bool, shown?: ?string, info?: bool, keep?: bool, blank?: ?string}>
     */
    abstract protected function mapFields(ReadResult $result): array;

    /**
     * @param  array{code: ?string, description: string, quantity: ?float, unit: ?string, unit_price: ?float, remark: ?string, problem: ?string}  $item
     */
    abstract protected function mapItem(array $item, ?Offering $offering, ReadResult $result): array;

    protected function itemsField(): string
    {
        return 'items';
    }

    protected function needsPrices(): bool
    {
        return true;
    }

    protected function sourceHint(): string
    {
        return 'Bisa dari PO klien, permintaan penawaran, atau surat lama.';
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\View::make('filament.company.rochi.read-summary')
                ->visible(fn (): bool => $this->readSummary !== null)
                ->columnSpanFull(),
            ...$form->getComponents(withHidden: true),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [$this->fillFromDocumentAction()];
    }

    protected function fillFromDocumentAction(): Action
    {
        return Action::make('fillFromDocument')
            ->label('Isi otomatis')
            ->icon('heroicon-m-document-arrow-up')
            ->modalHeading('Isi otomatis dari dokumen')
            ->modalDescription($this->sourceHint() . ' Berkas dibaca di server ini saja dan tidak disimpan.')
            ->modalSubmitActionLabel('Baca data')
            ->modalWidth(MaxWidth::TwoExtraLarge)
            ->form([
                Forms\Components\FileUpload::make('file')
                    ->label('PDF, Word, foto, atau catatan')
                    // Sebagian berkas Word dikenali sebagai zip. Berkas .doc diterima supaya pesannya jelas saat dibaca.
                    ->acceptedFileTypes(['application/pdf', self::WORD, 'application/msword', 'application/zip', 'text/*', 'image/jpeg', 'image/png', 'image/webp'])
                    ->mimeTypeMap(['docx' => self::WORD, 'txt' => 'text/plain'])
                    ->maxSize(12288)
                    ->storeFiles(false)
                    ->helperText('PDF, Word (.docx), catatan (.txt), JPG, PNG, atau WebP, maksimal 12 MB. PDF dibaca sampai ' . TextExtractor::MAX_PAGES . ' halaman pertama.'),
                Forms\Components\Textarea::make('text')
                    ->label('Atau tempel teksnya')
                    ->placeholder("PT ...\nUp: Ibu ...\n1. Servo motor 750 W 2 unit\n2. Panel kontrol 1 set 7.250.000")
                    ->helperText('Salin pesan WhatsApp atau email apa adanya. Dipakai kalau tidak ada berkas.')
                    ->requiredWithout('file')
                    ->validationMessages(['required_without' => 'Unggah berkas di atas atau tempel teksnya di sini.'])
                    ->rows(7)
                    ->maxLength(20000),
                Forms\Components\Toggle::make('overwrite')
                    ->label('Timpa isian yang sudah ada')
                    ->helperText('Kalau mati, hanya isian kosong yang diisi.'),
            ])
            ->action(function (array $data, Action $action): void {
                $file = $data['file'] ?? null;
                $text = trim((string) ($data['text'] ?? ''));

                try {
                    $scan = $file instanceof TemporaryUploadedFile
                        ? app(TextExtractor::class)->fromFile($file->getRealPath())
                        : new ScannedText($text);
                } catch (UnreadableDocument $exception) {
                    Notification::make()->title('Dokumen belum bisa dibaca')->body($exception->getMessage())->danger()->persistent()->send();
                    $action->halt();

                    return;
                } finally {
                    if ($file instanceof TemporaryUploadedFile) {
                        $file->delete();
                    }
                }

                $this->applyReading($scan, $file instanceof TemporaryUploadedFile ? $file->getClientOriginalName() : 'teks tempelan', (bool) ($data['overwrite'] ?? false));
            });
    }

    private function applyReading(ScannedText $scan, string $source, bool $overwrite): void
    {
        $company = auth()->user()->currentCompany;
        $partyModel = $this->partyModel();
        $parties = $partyModel::query()->pluck('name', 'id');

        $result = app(DocumentReader::class)->read(
            $scan,
            [$company->name, ...($company->profile?->ownDetails() ?? [])],
            $parties->values()->all(),
        );

        $summary = ['source' => $source, 'read' => [], 'check' => [], 'empty' => [], 'kept' => [], 'warnings' => $result->warnings];

        $this->fillParty($result, $parties->all(), $overwrite, $summary);

        foreach ($this->mapFields($result) as $field => $mapped) {
            $mapped['sure'] = $mapped['sure'] && ! $result->usedOcr;
            $this->fillField($field, $mapped, $overwrite, $summary);
        }

        $this->fillItems($result, $overwrite, $summary);
        $this->readSummary = $summary;
        $this->resetErrorBag();

        $count = count($summary['read']) + count($summary['check']);
        $toCheck = count($summary['check']);

        Notification::make()
            ->title($count ? count($summary['read']) . ' isian terbaca' . ($toCheck ? ", {$toCheck} perlu dicek" : '') : 'Tidak ada data yang bisa dipakai')
            ->body($count ? 'Periksa hasilnya sebelum menekan Buat.' : 'Coba tempel teksnya, atau isi formulirnya sendiri.')
            ->status($count ? 'success' : 'warning')
            ->send();
    }

    private function fillParty(ReadResult $result, array $parties, bool $overwrite, array &$summary): void
    {
        $label = $this->partyField() === 'client_id' ? 'Klien' : 'Pemasok';
        $name = $result->value('party');
        $this->newParty = null;

        if (! $name) {
            $summary['empty'][] = $label;
            $this->clearField($this->partyField(), $overwrite);

            return;
        }

        $id = array_search($name, $parties, true);

        if ($id === false) {
            $this->newParty = [
                'name' => mb_substr($name, 0, 255),
                'contact' => $result->value('contact'),
                'phone' => $result->value('phone'),
                'email' => $result->value('email'),
                'address' => $result->value('address'),
            ];
            $summary['check'][] = ['label' => $label, 'value' => "{$name}, belum ada di daftar"];
            $this->clearField($this->partyField(), $overwrite);

            return;
        }

        $this->fillField($this->partyField(), ['label' => $label, 'value' => (string) $id, 'sure' => $result->isSure('party') && ! $result->usedOcr, 'shown' => $name], $overwrite, $summary);
    }

    private function fillField(string $field, array $mapped, bool $overwrite, array &$summary): void
    {
        if ($mapped['info'] ?? false) {
            if (filled($mapped['value'])) {
                $summary['check'][] = ['label' => $mapped['label'], 'value' => $mapped['value']];
            }

            return;
        }

        if (blank($mapped['value'])) {
            $summary['empty'][] = $mapped['label'];

            if (! ($mapped['keep'] ?? false)) {
                $this->clearField($field, $overwrite, $mapped['blank'] ?? null);
            }

            return;
        }

        if (! $overwrite && filled($this->data[$field] ?? null) && ! ($mapped['default'] ?? false)) {
            if ((string) $this->data[$field] !== $mapped['value']) {
                $summary['kept'][] = $mapped['label'];
            }

            return;
        }

        $this->data[$field] = $mapped['value'];
        $summary[$mapped['sure'] ? 'read' : 'check'][] = ['label' => $mapped['label'], 'value' => $mapped['shown'] ?? $mapped['value']];
    }

    /**
     * Isian dari dokumen sebelumnya tidak boleh tertinggal saat ditimpa, supaya data dua klien tidak tercampur.
     */
    private function clearField(string $field, bool $overwrite, ?string $blank = null): void
    {
        if ($overwrite) {
            $this->data[$field] = $blank;
        }
    }

    private function fillItems(ReadResult $result, bool $overwrite, array &$summary): void
    {
        $field = $this->itemsField();

        if (! $result->items) {
            $summary['empty'][] = 'Daftar barang';

            if ($overwrite) {
                $this->data[$field] = [(string) Str::uuid() => $this->mapItem(['code' => null, 'description' => '', 'quantity' => 1.0, 'unit' => null, 'unit_price' => null, 'remark' => null, 'problem' => null], null, $result)];
            }

            return;
        }

        $hasItems = collect($this->data[$field] ?? [])->contains(static fn (array $row) => filled($row['offering_id'] ?? null) || filled($row['name'] ?? null) || filled($row['description'] ?? null));

        if ($hasItems && ! $overwrite) {
            $summary['kept'][] = 'Daftar barang';

            return;
        }

        $offerings = Offering::query()->get()->keyBy(static fn (Offering $offering) => self::comparable($offering->name));

        $this->data[$field] = collect($result->items)
            ->mapWithKeys(fn (array $item) => [
                (string) Str::uuid() => $this->mapItem(
                    [...$item, 'description' => mb_substr($item['description'], 0, 2000)],
                    $offerings[self::comparable($item['description'])] ?? $offerings[self::comparable(Str::before($item['description'], "\n"))] ?? null,
                    $result,
                ),
            ])
            ->all();

        $problems = collect($result->items)->filter(static fn (array $item) => $item['problem'] !== null)->count();
        $withoutPrice = $this->needsPrices() ? collect($this->data[$field])->filter(static fn (array $row) => (float) preg_replace('/\D/', '', (string) ($row['unit_price'] ?? '')) === 0.0)->count() : 0;

        $summary[$problems || $withoutPrice || $result->hasDoubtfulItems ? 'check' : 'read'][] = [
            'label' => 'Daftar barang',
            'value' => count($result->items) . ' baris' . ($problems ? ", {$problems} perlu dicek" : '') . ($withoutPrice ? ", {$withoutPrice} belum ada harganya" : ''),
        ];
    }

    /**
     * Baris pertama menjadi nama barang, sisanya menjadi spesifikasi.
     *
     * @return array{0: string, 1: ?string}
     */
    protected static function splitItem(string $text): array
    {
        [$name, $detail] = [...explode("\n", trim($text), 2), ''];

        return mb_strlen($name) > 255 ? [mb_substr($name, 0, 255), trim($text)] : [trim($name), trim($detail) ?: null];
    }

    private static function comparable(string $name): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name)));
    }

    protected static function formatPrice(?float $price): string
    {
        return CurrencyConverter::convertCentsToFormatSimple((int) round(($price ?? 0) * 100), CurrencyAccessor::getFormCurrency());
    }

    protected static function formatQuantity(?float $quantity): ?string
    {
        return $quantity === null ? null : (string) $quantity;
    }

    /**
     * @return class-string<Client> | class-string<Vendor>
     */
    private function partyModel(): string
    {
        return $this->partyField() === 'client_id' ? Client::class : Vendor::class;
    }

    public function addPartyFromDocument(): void
    {
        $model = $this->partyModel();

        if (! $this->newParty) {
            return;
        }

        abort_unless(auth()->user()->can('create', $model), 403);

        $contact = $this->newParty['contact'] ? [
            'first_name' => $this->newParty['contact'],
            'last_name' => null,
            'email' => $this->newParty['email'],
            'phones' => $this->newParty['phone'] ? [['type' => 'primary', 'data' => ['number' => $this->newParty['phone']]]] : [],
        ] : null;
        $address = $this->newParty['address'] ? ['address_line_1' => mb_substr($this->newParty['address'], 0, 255), 'country_code' => 'ID'] : null;

        $party = DB::transaction(fn () => $model::createWithRelations(array_filter([
            'name' => $this->newParty['name'],
            'currency_code' => CurrencyAccessor::getDefaultCurrency(),
            ...($model === Client::class
                ? ['primaryContact' => $contact, 'billingAddress' => $address]
                : ['type' => 'regular', 'contact' => $contact, 'address' => $address ? ['type' => 'general', ...$address] : null]),
        ])));

        $this->data[$this->partyField()] = (string) $party->getKey();
        $label = $model === Client::class ? 'Klien' : 'Pemasok';
        $this->readSummary['check'] = array_values(array_filter($this->readSummary['check'], static fn (array $row) => $row['label'] !== $label));
        $this->readSummary['read'] = [['label' => $label, 'value' => $party->name], ...$this->readSummary['read']];
        $this->newParty = null;

        Notification::make()->title("{$party->name} ditambahkan")->success()->send();
    }
}
