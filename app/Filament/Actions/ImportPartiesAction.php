<?php

namespace App\Filament\Actions;

use App\Models\Common\Client;
use App\Models\Common\Vendor;
use App\Services\Rochi\PartyImporter;
use App\Services\Rochi\UnreadableSheet;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportPartiesAction
{
    /**
     * @param  class-string<Client> | class-string<Vendor>  $model
     */
    public static function make(string $model): Action
    {
        $label = $model === Client::class ? 'klien' : 'pemasok';

        return Action::make('importParties')
            ->label('Impor Excel')
            ->icon('heroicon-m-arrow-up-tray')
            ->color('gray')
            ->authorize(static fn () => auth()->user()->can('create', $model))
            ->modalHeading("Impor {$label} dari Excel")
            ->modalDescription('Kolom yang dikenali: Nama PT, Alamat, Kota, Kode Pos, PIC, Telepon, Email, Website, Catatan. Hanya Nama PT yang wajib. PT yang namanya sudah ada akan diperbarui.')
            ->modalSubmitActionLabel('Impor')
            ->form([
                FileUpload::make('file')
                    ->label('Berkas Excel atau CSV')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/csv'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required()
                    ->helperText('.xlsx atau .csv, maksimal 5 MB. Berkas .xls lama perlu disimpan ulang sebagai .xlsx.'),
            ])
            ->extraModalFooterActions([
                Action::make('downloadExample')
                    ->label('Unduh contoh Excel')
                    ->color('gray')
                    ->action(static fn () => self::example($label)),
            ])
            ->action(static function (array $data, Action $action) use ($model, $label): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['file'];

                try {
                    $result = app(PartyImporter::class)->import($file->getRealPath(), mb_strtolower($file->getClientOriginalExtension()), $model);
                } catch (UnreadableSheet $exception) {
                    Notification::make()->title('Excel belum bisa diimpor')->body($exception->getMessage())->danger()->persistent()->send();
                    $action->halt();

                    return;
                } finally {
                    $file->delete();
                }

                $skipped = $result['skipped'];

                Notification::make()
                    ->title("{$result['created']} {$label} ditambahkan, {$result['updated']} diperbarui")
                    ->body($skipped ? e(implode('. ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? '. Dan ' . (count($skipped) - 5) . ' baris lain' : '') . '.') : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->persistent($skipped !== [])
                    ->send();
            });
    }

    private static function example(string $label): StreamedResponse
    {
        return response()->streamDownload(static function () {
            $path = tempnam(sys_get_temp_dir(), 'pt');
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues(['Nama PT', 'Alamat', 'Kota', 'Kode Pos', 'PIC', 'Telepon', 'Email', 'Website', 'Catatan']));
            $writer->addRow(Row::fromValues(['[Nama PT]', '[Jalan dan nomor]', '[Kota]', '', '[Nama PIC]', '[Nomor telepon]', '', '', 'Baris contoh, hapus sebelum diimpor']));
            $writer->close();
            readfile($path);
            unlink($path);
        }, "contoh-data-{$label}.xlsx");
    }
}
