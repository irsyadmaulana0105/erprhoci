@php
    $company = $letter->company;
    $profile = $company->profile;
    $setting = $profile?->letter ?? [];
    $phones = implode(' / ', array_filter([$profile?->whatsapp, $profile?->phone_number]));
    $isChecked = $letter->isChecked();
    $missing = $letter->missing();
    $checklist = $letter->checklist();
    $offices = $profile?->lines('offices') ?: [];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') {{ str_replace('/', '-', (string) $letter->value('number')) }}</title>
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    @vite('resources/css/surat.css')
</head>
<body @class(['checked' => $isChecked, 'preview' => $isPreview])>
    <div class="workspace">
        <main class="paper">
            <p class="draft-stamp">DRAF, belum diperiksa</p>
            <table class="sheet" role="presentation">
                <thead>
                    <tr><td>
                        <header class="letterhead">
                            @if ($profile?->logo)
                                <img src="{{ $profile->logo_url }}" alt="{{ $company->name }}">
                            @endif
                            <div>
                                <strong class="company">{{ mb_strtoupper($company->name) }}</strong>
                                @if (filled($setting['legal_name'] ?? null))
                                    <strong>{{ mb_strtoupper($setting['legal_name']) }}</strong>
                                @endif
                                @forelse ($offices as $office)
                                    <span><b>{{ $office['title'] }}{{ $office['text'] ? ':' : '' }}</b> {{ $office['text'] }}</span>
                                @empty
                                    @if ($profile?->address && ! $profile->address->isIncomplete())
                                        <span>{{ implode(', ', $profile->address->address_string) }}</span>
                                    @endif
                                @endforelse
                                @if ($phones || $profile?->email)
                                    <span>
                                        @if ($phones)<b>WhatsApp:</b> {{ $phones }}@endif
                                        @if ($phones && $profile?->email) | @endif
                                        @if ($profile?->email)<b>Email:</b> {{ $profile->email }}@endif
                                    </span>
                                @endif
                                @if ($profile?->instagram)
                                    <span><b>Instagram:</b> {{ '@' . $profile->instagram }}</span>
                                @endif
                            </div>
                        </header>
                    </td></tr>
                </thead>
                <tbody>
                    <tr><td class="body">@yield('content')</td></tr>
                </tbody>
                <tfoot>
                    <tr><td>
                        <footer class="letterfoot">{{ implode('  •  ', array_filter([mb_strtoupper($company->name), $setting['footer'] ?? null])) }}</footer>
                    </td></tr>
                </tfoot>
            </table>
        </main>

        @unless ($isPreview)
            <aside class="panel" aria-labelledby="panel-title">
                <h2 id="panel-title">Periksa sebelum cetak</h2>
                <p>Cocokkan tiap isian lalu centang. Tekan isinya untuk melihat letaknya di surat.</p>
                @if ($missing)
                    <div class="alert" role="alert">
                        Masih kosong: {{ implode(', ', $missing) }}.
                        @if ($letter->editUrl())
                            <a href="{{ $letter->editUrl() }}">Lengkapi isian</a>
                        @endif
                    </div>
                @endif
                <p class="count"><strong id="count" aria-live="polite"></strong></p>
                <progress id="progress" max="{{ count($checklist) }}" value="0" aria-labelledby="count"></progress>
                <ul class="checks">
                    @foreach ($checklist as $key => $field)
                        <li>
                            <label>
                                <input type="checkbox" data-check="{{ $key }}" @checked($isChecked) @disabled($field['value'] === null) aria-describedby="value-{{ $key }}">
                                <span>{{ $field['label'] }}</span>
                            </label>
                            <button type="button" class="jump" id="value-{{ $key }}" data-jump="{{ $key }}">{{ $field['value'] ?? 'Belum diisi' }}</button>
                        </li>
                    @endforeach
                </ul>
                <p id="status" role="status"></p>
                <div class="actions">
                    <button type="button" class="primary" id="print" disabled>Cetak atau simpan PDF</button>
                    @if ($letter->editUrl())
                        <a class="secondary" href="{{ $letter->editUrl() }}">Ubah isinya</a>
                    @endif
                </div>
            </aside>
        @endunless
    </div>

    @unless ($isPreview)
        <script>
            (() => {
                const boxes = [...document.querySelectorAll('[data-check]')]
                const printButton = document.getElementById('print')
                const status = document.getElementById('status')
                const isComplete = @js($missing === []);
                let isSaved = @js($isChecked);

                const refresh = () => {
                    const done = boxes.filter((box) => box.checked).length
                    document.getElementById('count').textContent = `${done} dari ${boxes.length} sudah diperiksa`
                    document.getElementById('progress').value = done
                    const isReady = isComplete && done === boxes.length
                    printButton.disabled = ! isReady
                    document.body.classList.toggle('checked', isReady)
                    status.textContent = isReady
                        ? 'Semua sudah diperiksa. Surat siap dicetak.'
                        : isComplete ? `Centang ${boxes.length - done} lagi untuk membuka tombol cetak.` : 'Lengkapi isian yang kosong dulu.'
                }

                boxes.forEach((box) => box.addEventListener('change', refresh))

                document.querySelectorAll('[data-jump]').forEach((button) => button.addEventListener('click', () => {
                    const marks = [...document.querySelectorAll('.paper [data-field]')].filter((mark) => mark.dataset.field === button.dataset.jump)
                    const isStill = matchMedia('(prefers-reduced-motion: reduce)').matches
                    marks[0]?.scrollIntoView({ behavior: isStill ? 'auto' : 'smooth', block: 'center' })
                    marks.forEach((mark) => {
                        mark.classList.add('found')
                        setTimeout(() => mark.classList.remove('found'), 1800)
                    })
                }))

                printButton.addEventListener('click', async () => {
                    if (! isSaved) {
                        try {
                            const response = await fetch(@js(route('rochi.print.check', ['type' => $letter->type, 'id' => $letter->record->id])), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ hash: @js($letter->hash()) }),
                            })

                            if (! response.ok) {
                                status.textContent = response.status === 409 ? 'Isi surat sudah berubah. Muat ulang halaman ini lalu periksa lagi.' : 'Pemeriksaan gagal disimpan. Muat ulang halaman ini lalu coba lagi.'

                                return
                            }

                            isSaved = true
                        } catch {
                            status.textContent = 'Server tidak bisa dihubungi. Coba lagi sebentar.'

                            return
                        }
                    }

                    window.print()
                })

                refresh()
            })()
        </script>
    @endunless
</body>
</html>
