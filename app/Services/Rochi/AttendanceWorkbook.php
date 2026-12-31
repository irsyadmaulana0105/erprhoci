<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\DayStatus;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Rekap absen satu bulan dalam Excel: lembar Rekap per orang dan lembar Harian per hari.
 */
class AttendanceWorkbook
{
    public function __construct(private readonly AttendanceCalendar $calendar) {}

    /**
     * @param  Collection<int, Employeeship>  $members
     * @param  array<int, array<string, array{status: ?DayStatus, record: ?Attendance, isTrip: bool, note: ?string}>>  $months
     */
    public function write(string $path, Collection $members, array $months, string $timezone): void
    {
        $options = new Options;
        $options->setColumnWidth(26, 1, 2);
        $options->setColumnWidthForRange(17, 3, 11);
        $writer = new Writer($options);
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Rekap')->setSheetView((new SheetView)->setFreezeRow(2));
        $this->header($writer, ['Nama', 'Kelompok', 'Hadir', 'Terlambat', 'Terlambat (menit)', 'Dinas luar', 'Sakit', 'Izin', 'Cuti', 'Alpa', 'Lama kerja (jam)']);

        foreach ($members as $member) {
            $sum = $this->calendar->summary($months[$member->user_id]);
            $writer->addRow($this->row([
                $member->user->name, $member->member_type->getLabel(), $sum['hadir'], $sum['terlambat'], $sum['lateMinutes'], $sum['dinas'],
                $sum['sakit'], $sum['izin'], $sum['cuti'], $sum['alpa'], round($sum['workMinutes'] / 60, 2),
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Harian')->setSheetView((new SheetView)->setFreezeRow(2));
        $this->header($writer, ['Nama', 'Kelompok', 'Tanggal', 'Status', 'Masuk', 'Pulang', 'Terlambat (menit)', 'Lama kerja (jam)', 'Keterangan']);

        foreach ($members as $member) {
            foreach ($months[$member->user_id] as $date => $day) {
                if ($day['status'] === null || $day['status'] === DayStatus::Off) {
                    continue;
                }

                $record = $day['record'];
                $writer->addRow($this->row([
                    $member->user->name, $member->member_type->getLabel(), Carbon::parse($date), $day['status']->getLabel(),
                    $record?->in_at->timezone($timezone)->format('H:i'), $record?->out_at?->timezone($timezone)->format('H:i'),
                    $record?->late_minutes, $record?->out_at ? round($record->in_at->diffInMinutes($record->out_at) / 60, 2) : null,
                    implode('. ', array_filter([$record?->tripText(), $record && ! $record->out_at ? 'Belum absen pulang' : null, $record?->correction])),
                ]));
            }
        }

        $writer->close();
    }

    /**
     * @param  array<string>  $labels
     */
    private function header(Writer $writer, array $labels): void
    {
        $writer->addRow(Row::fromValues($labels, (new Style)->setFontBold()));
    }

    /**
     * Teks selalu ditulis sebagai teks, supaya nama atau catatan yang diawali "=" tidak dijalankan Excel sebagai rumus.
     *
     * @param  array<string | int | float | Carbon | null>  $values
     */
    private function row(array $values): Row
    {
        return new Row(array_map(static fn (string | int | float | Carbon | null $value) => match (true) {
            is_string($value) => new Cell\StringCell($value, null),
            $value instanceof Carbon => Cell::fromValue($value, (new Style)->setFormat('dd/mm/yyyy')),
            default => Cell::fromValue($value),
        }, $values));
    }
}
