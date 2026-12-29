@use('App\Filament\Company\Pages\Rochi')
@php
    $parts = ['hadir' => 'Tepat waktu', 'terlambat' => 'Terlambat', 'izin' => 'Sakit, izin, cuti', 'alpa' => 'Alpa'];
    $describe = static fn (array $day) => collect([...$parts, 'belum' => 'Belum ada absen'])->filter(static fn (string $label, string $key) => $day[$key] > 0)->map(static fn (string $label, string $key) => "{$label} {$day[$key]}");
@endphp
<section class="portal-card" aria-labelledby="team-heading">
    <div class="portal-card-head">
        <h2 id="team-heading">Kehadiran tim</h2>
        <a href="{{ Rochi\MonthlyRecap::getUrl() }}">Rekap bulanan</a>
    </div>

    @if ($team['total'] === 0)
        <p>Belum ada karyawan yang diberi akses Aplikasi karyawan. <a class="portal-link" href="{{ Rochi\Users::getUrl() }}">Tambah di Data karyawan</a>.</p>
    @else
        <p class="portal-team-now"><strong>{{ $team['present'] }}</strong> dari {{ $team['total'] }} orang sudah absen hari ini</p>
        <div class="portal-week" role="group" aria-label="Grafik kehadiran tujuh hari terakhir">
            @foreach ($team['days'] as $index => $day)
                <div @class(['portal-day', 'is-last' => $index > 3]) tabindex="0" role="img" aria-label="{{ $day['date'] }}: {{ $day['isOff'] ? 'libur' : $describe($day)->implode(', ') }}">
                    <span class="portal-day-bar">
                        @if ($day['isOff'])
                            <span class="portal-day-off">Libur</span>
                        @else
                            @foreach (array_reverse($parts) as $key => $label)
                                @if ($day[$key])
                                    <span class="is-{{ $key }}" style="height: {{ round($day[$key] / $team['total'] * 100, 2) }}%"></span>
                                @endif
                            @endforeach
                        @endif
                    </span>
                    <span class="portal-day-name">{{ $day['name'] }}</span>
                    <span class="portal-tip">
                        <span>{{ $day['date'] }}</span>
                        @forelse ($day['isOff'] ? ['Libur'] : $describe($day) as $line)
                            <span>{{ $line }}</span>
                        @empty
                            <span>Tidak ada catatan</span>
                        @endforelse
                    </span>
                </div>
            @endforeach
        </div>
        <ul class="portal-legend portal-small">
            @foreach ($parts as $key => $label)
                <li><span class="portal-swatch is-{{ $key }}" aria-hidden="true"></span>{{ $label }}</li>
            @endforeach
        </ul>
        <details class="portal-table">
            <summary>Lihat sebagai tabel</summary>
            <div class="overflow-x-auto">
                <table>
                    <thead><tr><th scope="col">Hari</th><th scope="col">Tepat</th><th scope="col">Telat</th><th scope="col">Izin</th><th scope="col">Alpa</th></tr></thead>
                    <tbody>
                        @foreach ($team['days'] as $day)
                            <tr><th scope="row">{{ $day['name'] }}{{ $day['isOff'] ? ', libur' : '' }}</th>@foreach ($parts as $key => $label)<td>{{ $day[$key] }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>
