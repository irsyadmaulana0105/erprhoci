@php
    use App\Enums\Rochi\PortalApp;
    use App\Filament\Company\Pages\Rochi\Users;
    use App\Filament\Company\Resources\Rochi\CashEntryResource;
    use App\Filament\Company\Resources\Rochi\ProjectResource;

    $nearest = $projects->first();
    $lateProjects = $projects->filter->isLate()->count();
    $rulesShown = $isSuperadmin && $day;
    $hasProjects = in_array(PortalApp::Projects, $apps, true);
    $tiles = [
        PortalApp::Documents->value => ['heroicon-s-document-text', array_sum(array_column($documents, 'unsent')), 'surat belum dikirim'],
        PortalApp::Attendance->value => ['heroicon-s-clock', ...($present !== null ? [$present, 'orang absen masuk'] : [$day['in'] ?? 'Belum', match (true) { ! ($day['in'] ?? null) => 'absen masuk', $day['isYesterday'] => 'masuk kemarin, belum pulang', default => 'jam masuk Anda' }])],
        PortalApp::Projects->value => ['heroicon-s-chart-bar-square', $projects->count(), $lateProjects ? "berjalan, {$lateProjects} terlambat" : 'proyek berjalan'],
        PortalApp::Cash->value => ['heroicon-s-banknotes', $cash ? $this::shortMoney($cash['difference']) : null, 'selisih kas bulan ini'],
    ];
    $todoShown = 5;
@endphp

<x-filament-panels::page>
    <div
        class="portal"
        x-data="@include('filament.company.rochi.clock-data')"
    >
        <header class="portal-top">
            <div>
                <h1>{{ $greeting }}</h1>
                <p>{{ $now->locale('id')->translatedFormat('l, j F Y') }}</p>
            </div>
            <p class="portal-clock"><span class="sr-only">Pukul </span><span wire:ignore x-text="clock">{{ $now->format('H:i') }}</span></p>
        </header>

        @if ($apps === [])
            <p class="max-w-prose text-gray-700 dark:text-gray-300">Akun Anda belum diberi akses ke aplikasi apa pun. Minta superadmin membukanya di menu Data karyawan.</p>
        @endif

        @if ($backup && $backup['isProblem'])
            <p class="portal-warning"><x-filament::icon icon="heroicon-m-exclamation-triangle" class="h-5 w-5" />{{ $backup['text'] }}</p>
        @endif

        <div @class(['portal-start', 'has-todo' => $todo !== null])>
            @if ($todo !== null)
                <section class="portal-card" aria-labelledby="todo-heading">
                    <h2 id="todo-heading">Perlu ditangani @if ($todo->isNotEmpty())<span>({{ $todo->count() }})</span>@endif</h2>
                    @if ($todo->isEmpty())
                        <p>Tidak ada yang terlambat atau jatuh tempo dalam {{ $daysBefore }} hari ke depan.</p>
                    @else
                        @include('filament.company.rochi.todo-list', ['items' => $todo->take($todoShown)])
                        @if ($todo->count() > $todoShown)
                            <details class="portal-more">
                                <summary>Tampilkan {{ $todo->count() - $todoShown }} lainnya</summary>
                                @include('filament.company.rochi.todo-list', ['items' => $todo->skip($todoShown)])
                            </details>
                        @endif
                    @endif
                </section>
            @endif

            @if ($apps !== [] || Users::canAccess())
                <nav aria-labelledby="apps-heading" class="portal-card">
                    <h2 id="apps-heading">Aplikasi</h2>
                    <div class="portal-apps">
                        @foreach ($apps as $app)
                            @php([$icon, $figure, $note] = $tiles[$app->value])
                            <a id="app-{{ $app->path() }}" class="portal-app" href="{{ $app->getUrl($company) }}">
                                <span class="portal-icon"><x-filament::icon :icon="$icon" class="h-6 w-6" /></span>
                                <span><span class="portal-app-name">{{ $app->getLabel() }}</span><span class="portal-small">{{ $note }}</span></span>
                                <strong>{{ $figure }}</strong>
                            </a>
                        @endforeach
                        @if (Users::canAccess())
                            <a id="app-pengguna" class="portal-app" href="{{ Users::getUrl() }}">
                                <span class="portal-icon"><x-filament::icon icon="heroicon-s-users" class="h-6 w-6" /></span>
                                <span><span class="portal-app-name">Data karyawan</span><span class="portal-small">akun terdaftar</span></span>
                                <strong>{{ $company->allUsers()->count() }}</strong>
                            </a>
                        @endif
                    </div>
                </nav>
            @endif
        </div>

        @if ($schedule)
            @include('filament.company.rochi.schedule-card')
        @endif

        <div @class(['portal-cols', 'has-main' => $cash || $documents, 'has-side' => $rulesShown || $hasProjects])>
            @if ($cash || $documents)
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
                </div>
            @endif

            @if ($rulesShown || $hasProjects)
                <div class="portal-side">
                    @if ($rulesShown)
                        @include('filament.company.rochi.team-attendance')
                        @include('filament.company.rochi.rules-card')
                    @endif

                    @if ($hasProjects && ! $isSuperadmin)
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

        @if ($backup && ! $backup['isProblem'])
            <p class="portal-small">{{ $backup['text'] }}</p>
        @endif
    </div>
</x-filament-panels::page>
