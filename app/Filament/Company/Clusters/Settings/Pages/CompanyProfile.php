<?php

namespace App\Filament\Company\Clusters\Settings\Pages;

use App\Enums\Setting\EntityType;
use App\Filament\Company\Clusters\Settings;
use App\Filament\Forms\Components\AddressFields;
use App\Filament\Forms\Components\Banner;
use App\Models\Setting\CompanyProfile as CompanyProfileModel;
use App\Services\Rochi\LetterText;
use App\Utilities\Localization\Timezone;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

use function Filament\authorize;

/**
 * @property Form $form
 */
class CompanyProfile extends Page
{
    use InteractsWithFormActions;

    protected static ?string $title = 'Identitas dan kop surat';

    protected static string $view = 'filament.company.pages.setting.company-profile';

    protected static ?string $cluster = Settings::class;

    public ?array $data = [];

    #[Locked]
    public ?CompanyProfileModel $record = null;

    public function getTitle(): string | Htmlable
    {
        return translate(static::$title);
    }

    public static function getNavigationLabel(): string
    {
        return translate(static::$title);
    }

    public function getMaxContentWidth(): MaxWidth | string | null
    {
        return MaxWidth::ScreenTwoExtraLarge;
    }

    public function mount(): void
    {
        $this->record = CompanyProfileModel::firstOrNew([
            'company_id' => auth()->user()->current_company_id,
        ]);

        abort_unless(static::canView($this->record), 404);

        $this->fillForm();
    }

    public function fillForm(): void
    {
        $data = $this->record->attributesToArray();

        $this->form->fill($data);
    }

    public function save(): void
    {
        try {
            $data = $this->form->getState();

            $this->handleRecordUpdate($this->record, $data);
        } catch (Halt $exception) {
            return;
        }

        $this->getSavedNotification()->send();
    }

    protected function updateTimezone(string $countryCode): void
    {
        $model = \App\Models\Setting\Localization::firstOrFail();

        $timezones = Timezone::getTimezonesForCountry($countryCode);

        if (! empty($timezones)) {
            $model->update([
                'timezone' => $timezones[0],
            ]);
        }
    }

    protected function getTimezoneChangeNotification(): Notification
    {
        return Notification::make()
            ->info()
            ->title('Timezone update required')
            ->body('You have changed your country or state. Please update your timezone to ensure accurate date and time information.')
            ->actions([
                \Filament\Notifications\Actions\Action::make('updateTimezone')
                    ->label('Ubah zona waktu')
                    ->url(Localization::getUrl()),
            ])
            ->persistent()
            ->send();
    }

    protected function getSavedNotification(): Notification
    {
        return Notification::make()
            ->success()
            ->title(__('filament-panels::resources/pages/edit-record.notifications.saved.title'));
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                $this->getIdentificationSection(),
                $this->getNeedsAddressCompletionAlert(),
                $this->getLocationDetailsSection(),
                $this->getLegalAndComplianceSection(),
                $this->getLetterSection(),
            ])
            ->model($this->record)
            ->statePath('data')
            ->operation('edit');
    }

    protected function getIdentificationSection(): Component
    {
        return Section::make('Identification')
            ->schema([
                Group::make()
                    ->schema([
                        TextInput::make('email')
                            ->email()
                            ->localizeLabel()
                            ->maxLength(255)
                            ->softRequired(),
                        TextInput::make('phone_number')
                            ->tel()
                            ->localizeLabel(),
                    ])->columns(1),
                static::logoField(),
            ])->columns();
    }

    protected static function logoField(): FileUpload
    {
        return FileUpload::make('logo')
            ->openable()
            ->maxSize(2048)
            ->localizeLabel()
            ->visibility('public')
            ->disk('public')
            ->directory('logos/company')
            ->imageResizeMode('contain')
            ->panelAspectRatio('1:1')
            ->panelLayout('integrated')
            ->removeUploadedFileButtonPosition('center bottom')
            ->uploadButtonPosition('center bottom')
            ->uploadProgressIndicatorPosition('center bottom')
            ->getUploadedFileNameForStorageUsing(
                static fn (TemporaryUploadedFile $file): string => (string) str($file->getClientOriginalName())
                    ->prepend(Auth::user()->currentCompany->id . '_'),
            )
            ->extraAttributes(['class' => 'w-32 h-32'])
            ->acceptedFileTypes(['image/png', 'image/jpeg']);
    }

    protected function getNeedsAddressCompletionAlert(): Component
    {
        return Banner::make('needsAddressCompletion')
            ->warning()
            ->title('Alamat belum lengkap')
            ->description('Lengkapi alamat perusahaan. Alamat ini tampil di dokumen cetak, dan di company profile kalau alamat kantor di sana kosong.')
            ->visible(fn (CompanyProfileModel $record) => $record->address->isIncomplete())
            ->columnSpanFull();
    }

    protected function getLocationDetailsSection(): Component
    {
        return Section::make('Alamat')
            ->relationship('address')
            ->schema([
                Hidden::make('type')
                    ->default('general'),
                AddressFields::make()
                    ->required()
                    ->softRequired()
                    ->disabledCountry(is_demo_environment()),
            ])
            ->columns(2);
    }

    protected function getLegalAndComplianceSection(): Component
    {
        return Section::make('Legal & Compliance')
            ->schema([
                Select::make('entity_type')
                    ->localizeLabel()
                    ->options(EntityType::class)
                    ->softRequired(),
                TextInput::make('tax_id')
                    ->localizeLabel('Tax ID')
                    ->maxLength(50),
            ])->columns();
    }

    protected function getLetterSection(): Component
    {
        $signatories = [
            'quotation' => 'Penanda tangan penawaran',
            'po_maker' => 'Pembuat PO',
            'po_approver' => 'Penyetuju PO',
            'delivery' => 'Pengirim di surat jalan',
        ];

        return Section::make('Kop dan penanda tangan surat')
            ->description('Dipakai di penawaran, purchase order, dan surat jalan.')
            ->schema([
                TextInput::make('letter.legal_name')
                    ->label('Nama badan hukum')
                    ->maxLength(120),
                TextInput::make('letter.footer')
                    ->label('Tulisan kaki surat')
                    ->maxLength(160),
                Textarea::make('letter.offices')
                    ->label('Alamat di kop surat')
                    ->helperText('Satu alamat per baris, misalnya "Main Office: Jl. ...". Kalau kosong, kop memakai alamat kantor di Company profile.')
                    ->rows(4)
                    ->maxLength(2000)
                    ->columnSpanFull(),
                ...collect($signatories)->flatMap(static fn (string $label, string $key) => [
                    TextInput::make("letter.{$key}_name")->label($label)->maxLength(120),
                    TextInput::make("letter.{$key}_title")->label('Jabatan')->maxLength(80),
                ])->all(),
                TextInput::make('letter.signature_name')
                    ->label('Pemilik gambar tanda tangan')
                    ->helperText('Tulis nama yang sama persis dengan nama penanda tangan. Gambar tidak muncul di atas nama lain.')
                    ->requiredWith('letter.signature_image')
                    ->maxLength(120),
                FileUpload::make('letter.signature_image')
                    ->label('Gambar tanda tangan dan stempel')
                    ->helperText('PNG berlatar transparan, maksimal 2 MB. Disimpan di server ini dan hanya muncul di surat yang meminta.')
                    ->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(2048)
                    ->disk('local')
                    ->directory('signatures')
                    ->visibility('private'),
                ...collect(LetterText::NOTE_LABELS)->map(static fn (string $label, string $key) => Textarea::make("letter.note_presets.{$key}")
                    ->label("Pilihan kalimat: {$label}")
                    ->helperText('Satu kalimat per baris. Baris pertama terisi otomatis di penawaran baru.')
                    ->afterStateHydrated(static fn (Textarea $component, ?string $state) => $component->state(filled($state) ? $state : implode("\n", LetterText::NOTES[$key])))
                    ->rows(5)
                    ->maxLength(3000))->values()->all(),
            ])->columns();
    }

    protected function handleRecordUpdate(CompanyProfileModel $record, array $data): CompanyProfileModel
    {
        if (isset($data['letter'])) {
            $data['letter'] = [...($record->letter ?? []), ...$data['letter']];
        }

        $record->fill($data);

        $keysToWatch = [
            'logo',
        ];

        if ($record->isDirty($keysToWatch)) {
            $this->dispatch('companyProfileUpdated');
        }

        $record->save();

        return $record;
    }

    /**
     * @return array<Action | ActionGroup>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return Action::make('save')
            ->label(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))
            ->submit('save')
            ->keyBindings(['mod+s']);
    }

    public static function canView(Model $record): bool
    {
        try {
            return authorize('update', $record)->allowed();
        } catch (AuthorizationException $exception) {
            return $exception->toResponse()->allowed();
        }
    }
}
