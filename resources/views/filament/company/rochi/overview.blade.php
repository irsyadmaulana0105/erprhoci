@php
    use App\Enums\Rochi\PortalApp;
    use App\Filament\Company\Pages\Rochi\AttendancePage;
    use App\Filament\Company\Resources\Rochi\CashEntryResource;
    use App\Filament\Company\Resources\Rochi\ProjectResource;

    $minute = round(($now->hour * 60 + $now->minute) / 14.4, 2);
    $nearest = $projects->first();
    $lateProjects = $projects->filter->isLate()->count();
    $hasProjects = in_array(PortalApp::Projects, $apps, true);
    $tiles = [
        PortalApp::Documents->value => ['heroicon-o-document-text', array_sum(array_column($documents, 'unsent')), 'surat belum dikirim'],
        PortalApp::Attendance->value => ['heroicon-o-clock', ...($day && $day['present'] !== null ? [$day['present'], 'orang absen masuk'] : [$day['in'] ?? 'Belum', $day['in'] ?? null ? 'jam masuk Anda' : 'absen masuk'])],
        PortalApp::Projects->value => ['heroicon-o-calendar-days', $projects->count(), $lateProjects ? "berjalan, {$lateProjects} terlambat" : 'proyek berjalan'],
        PortalApp::Cash->value => ['heroicon-o-banknotes', $cash ? $this::shortMoney($cash['difference']) : null, 'selisih kas bulan ini'],
    ];
@endphp

<x-filament-panels::page>
    <div
        class="portal"
        x-data="{
            offset: {{ $now->getTimestampMs() }} - Date.now(),
            clock: '{{ $now->format('H:i') }}',
            now: {{ $minute }},
            timer: null,
            init() {
                const format = new Intl.DateTimeFormat('en-GB', { timeZone: @js($now->timezoneName), hour: '2-digit', minute: '2-digit' })
                this.timer = setInterval(() => {
                    this.clock = format.format(Date.now() + this.offset)
                    const [hour, minute] = this.clock.split(':').map(Number)
                    this.now = (hour * 60 + minute) / 14.4
                }, 1000)
            },
            destroy() { clearInterval(this.timer) },
        }"
    >
        <header class="portal-top">
            <div>
                <h1>{{ $greeting }}</h1>
                <p>{{ $now->locale('id')->translatedFormat('l, j F Y') }}</p>
            </div>
            <p class="portal-clock"><span class="sr-only">Pukul </span><span wire:ignore x-text="clock">{{ $now->format('H:i') }}</span></p>
        </header>

        @if ($apps === [])
            <p class="max-w-prose text-gray-700 dark:text-gray-300">Akun Anda belum diberi akses ke aplikasi apa pun. Minta superadmin membukanya di menu Pengguna.</p>
        @endif

        <nav aria-label="Aplikasi" class="portal-tiles">
            @foreach ($apps as $app)
                @php([$icon, $figure, $note] = $tiles[$app->value])
                <a id="app-{{ $app->path() }}" class="portal-tile" href="{{ $app->getUrl($company) }}">
                    <span class="portal-icon"><x-filament::icon :icon="$icon" class="h-6 w-6" /></span>
                    <span class="portal-tile-text">
                        <span class="portal-tile-name">{{ $app->getLabel() }}</span>
                        <strong>{{ $figure }}</strong>
                        <span class="portal-small">{{ $note }}</span>
                    </span>
                </a>
            @endforeach
        </nav>

        <div @class(['portal-cols', 'has-main' => $cash || $documents || $showsAttention, 'has-side' => $day || $hasProjects])>
            @if ($cash || $documents || $showsAttention)
                <div class="portal-main">
                    @if ($cash)
                        <section class="portal-card" aria-labelledby="cash-heading">
                            <div class="portal-card-head">
                                <h2 id="cash-heading">Uang masuk dan keluar per bulan</h2>
                                <a href="{{ CashEntryResource::getUrl() }}">Buka catatan kas</a>
                            </div>

                            @if ($cash['top'] === 0)
                                <p>Belum ada catatan dalam enam bulan terakhir. <a class="portal-link" href="{{ CashEntryResource::getUrl() }}">Catat pemasukan atau biaya pertama</a>.</p>
                            @else
                                <ul class="portal-legend">
                                    <li><span class="portal-key is-in" aria-hidden="true"></span>Masuk <strong>{{ $this::shortMoney($cash['months'][5]['in']) }}</strong></li>
                                    <li><span class="portal-key is-out" aria-hidden="true"></span>Keluar <strong>{{ $this::shortMoney($cash['months'][5]['out']) }}</strong></li>
                                    <li class="portal-small">Angka bulan ini, dalam rupiah</li>
                                </ul>

                                @php($y = static fn (int $value) => round(100 - $value / $cash['top'] * 100, 2))
                                <div class="portal-chart" role="group" aria-label="Grafik enam bulan terakhir">
                                    <div class="portal-axis" aria-hidden="true"><span>{{ $this::shortMoney($cash['top']) }}</span><span>{{ $this::shortMoney(intdiv($cash['top'], 2)) }}</span><span>0</span></div>
                                    <div class="portal-plot">
                                        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                            @foreach (['in', 'out'] as $side)
                                                <polyline class="is-{{ $side }}" points="@foreach ($cash['months'] as $index => $month){{ round(($index + 0.5) / 6 * 100, 2) }},{{ $y($month[$side]) }} @endforeach" />
                                            @endforeach
                                        </svg>
                                        @foreach ($cash['months'] as $index => $month)
                                            <div @class(['portal-month', 'is-last' => $index > 3]) tabindex="0" role="img" aria-label="{{ $month['label'] }}: masuk {{ $this::money($month['in']) }}, keluar {{ $this::money($month['out']) }}">
                                                <span class="portal-dot is-in" style="top: {{ $y($month['in']) }}%"></span>
                                                <span class="portal-dot is-out" style="top: {{ $y($month['out']) }}%"></span>
                                                <span class="portal-tip">
                                                    <span>{{ $month['label'] }}</span>
                                                    <span><span class="portal-key is-in"></span><strong>{{ $this::money($month['in']) }}</strong> masuk</span>
                                                    <span><span class="portal-key is-out"></span><strong>{{ $this::money($month['out']) }}</strong> keluar</span>
                                                </span>
                                                <span class="portal-month-name">{{ \Illuminate\Support\Str::before($month['label'], ' ') }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <details class="portal-table">
                                    <summary>Lihat sebagai tabel</summary>
                                    <table>
                                        <thead><tr><th scope="col">Bulan</th><th scope="col">Masuk</th><th scope="col">Keluar</th></tr></thead>
                                        <tbody>
                                            @foreach ($cash['months'] as $month)
                                                <tr><th scope="row">{{ $month['label'] }}</th><td>{{ $this::money($month['in']) }}</td><td>{{ $this::money($month['out']) }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </details>
                            @endif

                            @if ($cash['unpaid'])
                                <p>Reimburse belum diganti {{ $cash['unpaid'] }}.</p>
                            @endif
                        </section>
                    @endif

                    @if ($documents)
                        <section class="portal-card" aria-labelledby="documents-heading">
                            <h2 id="documents-heading">Surat</h2>
                            <ul class="portal-rows">
                                @foreach ($documents as $document)
                                    <li>
                                        <a href="{{ $document['url'] }}"><strong>{{ $document['label'] }}</strong><span class="portal-small">{{ $document['status'] }}</span></a>
                                        <a href="{{ $document['create'] }}" class="portal-new"><span>Buat <span class="sr-only">{{ $document['label'] }} </span>baru</span></a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($showsAttention)
                        <section class="portal-card" aria-labelledby="attention-heading">
                            <h2 id="attention-heading">Perlu ditindaklanjuti</h2>
                @if ($lateItems->isEmpty() && $upcomingItems->isEmpty())
                    <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">
                        Tidak ada yang terlambat atau jatuh tempo dalam {{ $daysBefore }} hari ke depan.
                    </p>
                @endif

                @foreach (['Terlambat' => $lateItems, 'Segera' => $upcomingItems] as $heading => $items)
                    @if ($items->isNotEmpty())
                        <h3 @class([
                            'mt-5 text-sm font-semibold',
                            'text-danger-700 dark:text-danger-400' => $heading === 'Terlambat',
                            'text-gray-700 dark:text-gray-300' => $heading === 'Segera',
                        ])>{{ $heading }} ({{ $items->count() }})</h3>
                        <ul class="mt-2 divide-y divide-gray-300 border-y border-gray-300 dark:divide-gray-700 dark:border-gray-700">
                            @foreach ($items as $item)
                                <li>
                                    <a href="{{ $item->url }}" class="flex min-h-11 flex-col gap-x-6 gap-y-1 py-3 hover:bg-primary-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600 sm:flex-row sm:items-baseline sm:px-3 dark:hover:bg-gray-800">
                                        <span class="w-28 shrink-0 text-sm text-gray-600 dark:text-gray-400">{{ $item->label }}</span>
                                        <span class="min-w-0 flex-1 break-words"><strong class="block font-medium">{{ $item->title }}</strong><span class="portal-small">{{ $item->detail }}</span></span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach
                        </section>
                    @endif
                </div>
            @endif

            @if ($day || $hasProjects)
                <div class="portal-side">
                    @if ($day)
                        <section class="portal-card portal-shift" aria-labelledby="shift-heading">
                            <h2 id="shift-heading">Absen Anda hari ini</h2>
                            <p class="portal-shift-status">
                                @if (! $day['in'])
                                    Belum absen masuk
                                @elseif (! $day['out'])
                                    Masuk pukul {{ $day['in'] }}, belum absen pulang
                                @else
                                    Masuk pukul {{ $day['in'] }}, pulang pukul {{ $day['out'] }}
                                @endif
                            </p>
                            {{-- Garis 24 jam: batang untuk jam kerja, garis tegak untuk jam sekarang. --}}
                            <div class="portal-line" aria-hidden="true" wire:ignore>
                                @if ($day['from'] !== null)
                                    <span class="portal-line-work" style="left: {{ $day['from'] }}%; width: {{ max(0, ($day['until'] ?? $minute) - $day['from']) }}%" x-bind:style="{ left: '{{ $day['from'] }}%', width: Math.max(0, ({{ $day['until'] ?? 'now' }}) - {{ $day['from'] }}) + '%' }"></span>
                                @endif
                                <span class="portal-line-now" style="left: {{ $minute }}%" x-bind:style="{ left: now + '%' }"></span>
                            </div>
                            <div class="portal-hours" aria-hidden="true"><span>00</span><span>06</span><span>12</span><span>18</span><span>24</span></div>
                            @if ($day['journalMissing'])
                                <p>Jurnal MagangHub hari ini belum diisi.</p>
                            @endif
                            @if (! $day['out'] || $day['journalMissing'])
                                <a class="portal-button" href="{{ AttendancePage::getUrl() }}">{{ ! $day['in'] ? 'Absen masuk' : (! $day['out'] ? 'Absen pulang' : 'Isi jurnal') }}</a>
                            @endif
                        </section>
                    @endif

                    @if ($hasProjects)
                        <section class="portal-card" aria-labelledby="projects-heading">
                            <h2 id="projects-heading">Progres proyek</h2>
                            @if ($nearest)
                                <a class="portal-ring" href="{{ ProjectResource::getUrl('view', ['record' => $nearest]) }}">
                                    <span class="portal-ring-chart">
                                        <svg viewBox="0 0 120 120" aria-hidden="true">
                                            <circle cx="60" cy="60" r="52" />
                                            @if ($nearest->progress() > 0)
                                                <circle @class(['portal-ring-value', 'is-late' => $nearest->isLate()]) cx="60" cy="60" r="52" pathLength="100" stroke-dasharray="{{ $nearest->progress() }} 100" />
                                            @endif
                                        </svg>
                                        <strong>{{ $nearest->progress() }}%</strong>
                                    </span>
                                    <span class="portal-ring-name">{{ $nearest->name }}</span>
                                    <span class="portal-small">Target terdekat, {{ $nearest->end_date->locale('id')->translatedFormat('j M Y') }}{{ $nearest->isLate() ? ', terlambat' : '' }}</span>
                                </a>
                                @foreach ($projects->slice(1, 3) as $project)
                                    <a class="portal-project" href="{{ ProjectResource::getUrl('view', ['record' => $project]) }}">
                                        <span class="portal-project-text"><strong>{{ $project->name }}</strong><span>{{ $project->progress() }}%</span></span>
                                        <span class="portal-bar" aria-hidden="true"><span @class(['is-late' => $project->isLate()]) style="width: {{ $project->progress() }}%"></span></span>
                                        <span class="portal-small">Target {{ $project->end_date->locale('id')->translatedFormat('j M Y') }}{{ $project->isLate() ? ', terlambat' : '' }}</span>
                                    </a>
                                @endforeach
                                @if ($projects->count() > 4)
                                    <p>{{ $projects->count() - 4 }} proyek berjalan lainnya ada di daftar proyek.</p>
                                @endif
                            @else
                                <p>Belum ada proyek berstatus Berjalan.</p>
                            @endif
                        </section>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
