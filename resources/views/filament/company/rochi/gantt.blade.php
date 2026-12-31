@props(['chart', 'rowHeading' => 'Tugas', 'empty' => 'Belum ada tugas.'])

@php
    $width = $chart->totalDays() * $chart->dayWidth();
    $day = $chart->dayWidth();
    $today = $chart->todayOffset();
@endphp

@if ($chart->rows->isEmpty())
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $empty }}</p>
@else
    <div
        class="rochi-gantt"
        style="--gantt-day: {{ $day }}px; --gantt-width: {{ $width }}px"
        tabindex="0"
        role="region"
        aria-label="Grafik Gantt, geser ke samping untuk melihat tanggal lain"
        x-data
        x-init="$el.scrollLeft = {{ max(0, ($today ?? 0) - 7) * $day }}"
    >
        <table>
            <thead>
                <tr>
                    <th scope="col" class="rochi-gantt-name">{{ $rowHeading }}</th>
                    <th scope="col" class="rochi-gantt-head">
                        <span class="sr-only">Jadwal</span>
                        <div aria-hidden="true">
                            @foreach ($chart->months() as $month)
                                <span class="rochi-gantt-month" style="left: {{ $month['offset'] * $day }}px; width: {{ $month['days'] * $day }}px"><span>{{ $month['label'] }}</span></span>
                            @endforeach
                            @foreach ($chart->weeks() as $week)
                                <span class="rochi-gantt-week" style="left: {{ $week['offset'] * $day }}px">{{ $week['label'] }}</span>
                            @endforeach
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody>
                @foreach ($chart->rows as $row)
                    <tr>
                        <th scope="row" class="rochi-gantt-name">
                            @if ($row['url'])
                                <a href="{{ $row['url'] }}">{{ $row['label'] }}</a>
                            @else
                                <span>{{ $row['label'] }}</span>
                            @endif
                            @if ($row['detail'])
                                <small>{{ $row['detail'] }}</small>
                            @endif
                        </th>
                        <td class="rochi-gantt-lane">
                            @if ($today !== null)
                                <span class="rochi-gantt-today" style="left: {{ $today * $day }}px" aria-hidden="true"></span>
                            @endif
                            <div
                                @class(['rochi-gantt-bar', 'is-late' => $row['late']])
                                style="left: {{ $row['offset'] * $day }}px; width: {{ $row['days'] * $day }}px"
                                title="{{ $row['start']->locale('id')->translatedFormat('j M') }} sampai {{ $row['end']->locale('id')->translatedFormat('j M Y') }}, selesai {{ $row['progress'] }}%"
                            >
                                <span class="rochi-gantt-fill" style="width: {{ $row['progress'] }}%"></span>
                            </div>
                            <span class="rochi-gantt-note" style="left: {{ ($row['offset'] + $row['days']) * $day + 6 }}px">
                                <span class="sr-only">{{ $row['start']->locale('id')->translatedFormat('j F Y') }} sampai {{ $row['end']->locale('id')->translatedFormat('j F Y') }}, selesai</span>
                                {{ $row['progress'] }}%{{ $row['late'] ? ', terlambat' : '' }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($today !== null)
        <p class="mt-2 text-xs text-gray-600 dark:text-gray-300">Garis tegak menandai hari ini, {{ $chart->today->locale('id')->translatedFormat('j F Y') }}.</p>
    @endif
@endif
