<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Models\Rochi\WorkCertificate;
use App\Services\Rochi\WorkCertificateService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Arr;

class WorkCertificates extends EmployeePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'karyawan/surat-keterangan';

    protected static ?string $title = 'Surat keterangan kerja';

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static string $view = 'filament.company.rochi.table-page';

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::Certificate;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')
                ->label('Terbitkan surat')
                ->disabled(fn () => $this->missing() !== [])
                ->modalHeading('Terbitkan surat keterangan kerja')
                ->modalSubmitActionLabel('Terbitkan surat')
                ->form([
                    TextInput::make('purpose')->label('Keperluan')->placeholder('Misalnya pengajuan KPR')->helperText('Boleh dikosongkan.')->maxLength(200),
                ])
                ->action(static function (array $data, WorkCertificateService $service) {
                    $certificate = $service->issue(auth()->user(), Filament::getTenant(), $data['purpose'] ?? null);

                    Notification::make()->success()->title("Surat {$certificate->number} terbit")->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $seesAll = self::isSuperadmin();

        return $table
            ->query(static fn () => WorkCertificate::query()->unless($seesAll, static fn ($query) => $query->where('user_id', auth()->id())))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('Nomor')->weight('medium'),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable()->visible($seesAll),
                Tables\Columns\TextColumn::make('date')->label('Tanggal')->date('j M Y'),
                Tables\Columns\TextColumn::make('purpose')->label('Keperluan')->placeholder('Tidak disebutkan')->wrap(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('Buka surat')
                    ->button()
                    ->color('gray')
                    ->url(static fn (WorkCertificate $record) => route('rochi.print.certificate', $record->id), shouldOpenInNewTab: true),
            ])
            ->emptyStateIcon('heroicon-o-document-check')
            ->emptyStateHeading('Belum ada surat yang terbit')
            ->emptyStateDescription(null);
    }

    protected function getViewData(): array
    {
        $missing = $this->missing();

        return ['intro' => $missing === []
            ? 'Surat terbit dengan kop perusahaan. Cetak atau simpan sebagai PDF, lalu minta tanda tangan dan stempel.'
            : 'Surat belum bisa terbit karena ' . Arr::join($missing, ', ', ' dan ') . ' belum diisi. Superadmin mengisinya di Data karyawan dan Pengaturan aplikasi karyawan.'];
    }

    /**
     * @return array<string>
     */
    private function missing(): array
    {
        return app(WorkCertificateService::class)->missing(auth()->user(), Filament::getTenant());
    }
}
