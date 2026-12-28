<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Filament\Company\Clusters\Settings\Pages\CompanyProfile;
use App\Models\Company;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;

/**
 * Isi halaman depan yang bisa dibuka tanpa login. Kop surat dan alamat tetap di Pengaturan.
 */
class CompanyProfilePage extends CompanyProfile
{
    protected static ?string $slug = 'company-profile';

    protected static ?string $title = 'Company profile';

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $cluster = null;

    public static function canAccess(): bool
    {
        $company = Filament::getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }

    public static function getNavigationLabel(): string
    {
        return static::$title;
    }

    public function getTitle(): string
    {
        return static::$title;
    }

    public function getSubheading(): string
    {
        return $this->record->is_public
            ? 'Sudah tampil. Siapa pun yang membuka alamat portal bisa membacanya tanpa login.'
            : 'Belum tampil. Pengunjung masih diarahkan ke halaman login.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label(fn () => $this->record->is_public ? 'Buka halaman' : 'Pratinjau')
                ->color('gray')
                ->url(fn () => route('portal.home', $this->record->is_public ? [] : ['pratinjau' => 1]))
                ->openUrlInNewTab(),
        ];
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Pembuka')
                    ->schema([
                        Toggle::make('is_public')
                            ->label('Tampilkan tanpa login')
                            ->helperText('Periksa lewat Pratinjau sebelum dinyalakan. Pratinjau menampilkan isi yang sudah disimpan.')
                            ->columnSpanFull(),
                        TextInput::make('tagline')
                            ->label('Kalimat pembuka')
                            ->helperText('Satu kalimat tentang apa yang perusahaan kerjakan dan untuk siapa.')
                            ->maxLength(160)
                            ->columnSpanFull(),
                        FileUpload::make('cover_image')
                            ->label('Foto utama')
                            ->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                            ->maxSize(6144)
                            ->disk('public')
                            ->directory('covers')
                            ->visibility('public')
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth('1920')
                            ->imageResizeUpscale(false)
                            ->helperText('Foto mendatar, PNG, JPG, atau WebP, maksimal 6 MB.'),
                        static::logoField(),
                    ])->columns(),
                Section::make('Tentang dan layanan')
                    ->schema([
                        self::text('about', 'Tentang perusahaan', rows: 6),
                        self::text('services', 'Layanan', 'Satu layanan per baris. Tulis "Nama layanan: keterangan" kalau perlu keterangan.'),
                    ]),
                Section::make('Visi, misi, dan nilai')
                    ->schema([
                        self::text('vision', 'Visi', rows: 3, maxLength: 2000)->columnSpanFull(),
                        self::text('mission', 'Misi', 'Satu misi per baris.'),
                        self::text('values', 'Nilai', 'Satu nilai per baris.'),
                    ])->columns(),
                Section::make('Klien, mitra, dan sertifikat')
                    ->schema([
                        self::text('clients', 'Klien', 'Satu nama per baris. Cantumkan yang memang pernah dikerjakan.', 6),
                        self::text('partners', 'Mitra', 'Satu nama per baris.', 6),
                        self::text('certifications', 'Sertifikat dan izin', 'Satu per baris, sertakan nomor dan masa berlakunya.', 6)->columnSpanFull(),
                    ])->columns(),
                Section::make('Kontak')
                    ->schema([
                        self::text('offices', 'Alamat kantor', 'Satu alamat per baris, misalnya "Workshop: Jl. ...". Kalau kosong, yang tampil alamat di Pengaturan.', 4)->columnSpanFull(),
                        TextInput::make('email')
                            ->label('Email')
                            ->helperText('Permintaan katalog dari pengunjung dikirim ke alamat ini.')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('phone_number')->label('Telepon')->tel()->maxLength(30),
                        TextInput::make('whatsapp')->label('WhatsApp')->tel()->placeholder('0812xxxxxxxx')->maxLength(30),
                        TextInput::make('instagram')->label('Akun Instagram')->prefix('@')->regex('/^[A-Za-z0-9._]+$/')->maxLength(60),
                    ])->columns(),
            ])
            ->model($this->record)
            ->statePath('data')
            ->operation('edit');
    }

    private static function text(string $name, string $label, ?string $help = null, int $rows = 8, int $maxLength = 5000): Textarea
    {
        return Textarea::make($name)->label($label)->helperText($help)->rows($rows)->maxLength($maxLength);
    }
}
