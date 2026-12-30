<x-filament-panels::page>
    <div class="portal month-print">
        <section class="portal-card" aria-labelledby="month-heading">
            <p class="print-only">{{ $user->name }}, riwayat absen</p>
            @include('filament.company.rochi.month-head')

            <dl class="month-totals">
                @foreach (['Hadir' => $totals['hadir'], 'Terlambat' => $totals['terlambat'], 'Dinas luar' => $totals['dinas'], 'Sakit' => $totals['sakit'], 'Izin' => $totals['izin'], 'Cuti' => $totals['cuti'], 'Alpa' => $totals['alpa']] as $label => $total)
                    <div><dt>{{ $label }}</dt><dd>{{ $total }}</dd></div>
                @endforeach
            </dl>

            <div class="portal-calendar">
                @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $name)
                    <span class="portal-weekday" aria-hidden="true">{{ $name }}</span>
                @endforeach
                @if ($blanks)
                    <span style="grid-column: span {{ $blanks }}" aria-hidden="true"></span>
                @endif
                @foreach ($days as $date)
                    <button
                        type="button"
                        wire:key="day-{{ $monthName }}-{{ $date['number'] }}"
                        wire:click="showDay({{ $date['number'] }})"
                        aria-pressed="{{ $date['isChosen'] ? 'true' : 'false' }}"
                        aria-label="{{ $date['name'] }}{{ $date['isToday'] ? ', hari ini' : '' }}: {{ $date['in'] ? "masuk {$date['in']}, " . ($date['out'] ? "pulang {$date['out']}" : 'belum absen pulang') : ($date['status']?->getLabel() ?? 'tidak ada absen') }}{{ $date['note'] ? ", {$date['note']}" : '' }}"
                        @class(['portal-date', 'is-present' => $date['in'], 'is-open' => $date['in'] && ! $date['out'], 'is-today' => $date['isToday'], 'is-red' => $date['isRed'], "is-{$date['status']?->value}" => $date['status']])
                    >
                        <strong>{{ $date['number'] }}</strong>
                        @if ($date['in'])
                            <span>{{ $date['in'] }}</span>
                            <span>{{ $date['out'] ?? 'belum' }}</span>
                            @if ($date['mark'])<em>{{ $date['mark'] }}</em>@endif
                        @elseif ($date['status'])
                            <em>{{ $date['status']->getLabel() }}</em>
                        @endif
                    </button>
                @endforeach
            </div>
            @if ($holidays->isNotEmpty())
                <div class="red-dates">
                    <h3>Tanggal merah dan cuti bersama</h3>
                    <ul>
                        @foreach ($holidays as $holiday)
                            <li><strong>{{ $holiday->date->locale('id')->translatedFormat('l, j F') }}</strong> <span>{{ $holiday->label() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <p class="portal-small">Angka di tanggal adalah jam masuk dan jam pulang. Tekan tanggalnya untuk melihat lokasi dan lama kerja di bawah. {{ $hasSchedule ? 'Alpa adalah hari kerja tanpa absen dan tanpa izin yang disetujui.' : 'Terlambat dan alpa belum dihitung karena jam kerja belum diisi superadmin.' }}</p>
        </section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
