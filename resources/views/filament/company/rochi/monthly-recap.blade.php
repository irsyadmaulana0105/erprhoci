@use('App\Services\Rochi\AttendanceCalendar')
<x-filament-panels::page>
    <div class="portal month-print">
        <section class="portal-card" aria-labelledby="month-heading">
            <p class="print-only">{{ $company->name }}, rekap absen</p>
            @include('filament.company.rochi.month-head')

            @if ($rows->isEmpty())
                <p>Belum ada orang dengan akses ke Aplikasi karyawan. Superadmin menambahkannya di menu Data karyawan.</p>
            @else
                <div class="recap-scroll" tabindex="0" role="region" aria-labelledby="month-heading">
                    <table class="recap">
                        <thead>
                            <tr>
                                <th scope="col">Nama</th>
                                @foreach (['Hadir', 'Terlambat', 'Dinas luar', 'Sakit', 'Izin', 'Cuti', 'Alpa', 'Lama kerja'] as $label)
                                    <th scope="col">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <th scope="row">{{ $row['name'] }}<small>{{ $row['type'] }}</small></th>
                                    <td>{{ $row['hadir'] }}</td>
                                    <td>{{ $row['terlambat'] }}@if ($row['lateMinutes'])<small>{{ AttendanceCalendar::hours($row['lateMinutes']) }}</small>@endif</td>
                                    <td>{{ $row['dinas'] }}</td>
                                    <td>{{ $row['sakit'] }}</td>
                                    <td>{{ $row['izin'] }}</td>
                                    <td>{{ $row['cuti'] }}</td>
                                    <td>{{ $row['alpa'] }}</td>
                                    <td>{{ AttendanceCalendar::hours($row['workMinutes']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="portal-small">
                    @if ($hasSchedule)
                        Dalam hari. Hadir sudah termasuk yang terlambat dan dinas luar. Alpa adalah hari kerja tanpa absen dan tanpa izin yang disetujui.
                    @else
                        Terlambat dan alpa belum dihitung karena jam kerja belum diisi. Superadmin mengisinya di Pengaturan.
                    @endif
                </p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
