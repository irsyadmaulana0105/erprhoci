@php
    $company = $letter->company;
    $profile = $company->profile;
    $setting = $profile?->letter ?? [];
    $phones = implode(' / ', array_filter([$profile?->whatsapp, $profile?->phone_number]));
    $isChecked = $letter->isChecked();
    $missing = $letter->missing();
    $checklist = $letter->checklist();
    $offices = $profile?->letterOffices() ?? [];
    $isEditing = $letter->isEditing;
    $socials = array_filter(['Instagram' => $profile?->instagram ? '@' . $profile->instagram : null, 'Facebook' => $profile?->facebook]);
    $canEdit = ! $isPreview && $letter->canBeEdited();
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
<body @class(['checked' => $isChecked && ! $isEditing, 'preview' => $isPreview, 'editing' => $isEditing])>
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
                                @if ($socials)
                                    <span>@foreach ($socials as $name => $account)@unless ($loop->first) | @endunless<b>{{ $name }}:</b> {{ $account }}@endforeach</span>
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
                        <footer class="letterfoot"><b>{{ mb_strtoupper($company->name) }}</b>@if (filled($setting['footer'] ?? null)) • {{ $setting['footer'] }}@endif</footer>
                    </td></tr>
                </tfoot>
            </table>
        </main>

        @if ($isEditing)
            <aside class="panel" aria-labelledby="panel-title">
                <h2 id="panel-title">Ubah isi surat</h2>
                <p>Tekan teks bergaris biru di surat lalu ketik. Isian yang dikosongkan tidak ikut dicetak.</p>
                <ul class="hints">
                    <li>Total dan PPN dihitung ulang setelah disimpan.</li>
                    @if ($letter->type === 'penawaran')<li>Angka hari di masa berlaku ikut mengubah tanggal berakhirnya.</li>@endif
                    @if ($letter->hasLockedNumber())<li>Nomor terkunci karena surat sudah dikirim.</li>@endif
                    <li>Nama PT dan alamat yang diubah di sini hanya berlaku untuk surat ini.</li>
                    <li>Tambah atau hapus baris barang lewat <a href="{{ $letter->editUrl() }}">formulir lengkap</a>.</li>
                </ul>
                <p id="status" role="status">Belum ada yang diubah.</p>
                <div id="errors" class="alert" role="alert" hidden></div>
                <div class="actions">
                    <button type="button" class="primary" id="save" disabled>Simpan perubahan</button>
                    <a class="secondary" id="cancel" href="{{ $letter->printUrl() }}">Batal</a>
                </div>
            </aside>
        @elseif (! $isPreview)
            <aside class="panel" aria-labelledby="panel-title">
                <h2 id="panel-title">Periksa sebelum cetak</h2>
                <p class="state"><span @class(['chip', 'sent' => $letter->isSent()])>{{ $letter->isSent() ? 'Terkirim' : 'Draf' }}</span> {{ $letter->value('number') }}</p>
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
                    @if ($canEdit)
                        <a class="secondary" href="{{ $letter->printUrl(['ubah' => 1]) }}">Ubah langsung di surat</a>
                        <a class="secondary" href="{{ $letter->editUrl() }}">Buka formulir</a>
                    @endif
                </div>
            </aside>
        @endif
    </div>

    @if ($isEditing)
        <script>
            (() => {
                const fields = [...document.querySelectorAll('[data-edit]')]
                const read = (field) => (field.value ?? field.innerText).replace(/\u00a0/g, ' ').replace(/\r/g, '').trim()
                const original = new Map(fields.map((field) => [field, read(field)]))
                const save = document.getElementById('save')
                const status = document.getElementById('status')
                const errors = document.getElementById('errors')
                const changed = () => fields.filter((field) => read(field) !== original.get(field))
                let isLeaving = false

                const refresh = () => {
                    const count = changed().length
                    save.disabled = count === 0
                    status.textContent = count ? `${count} bagian diubah, belum disimpan.` : 'Belum ada yang diubah.'
                }

                const showErrors = (messages) => {
                    errors.replaceChildren(...messages.map((message) => Object.assign(document.createElement('p'), { textContent: message })))
                    errors.hidden = messages.length === 0
                }

                fields.forEach((field) => field.addEventListener('input', () => {
                    field.removeAttribute('aria-invalid')
                    // Browser meninggalkan <br> di isian yang sudah kosong, sehingga petunjuknya tidak muncul.
                    if (field.isContentEditable && read(field) === '') field.replaceChildren()
                    refresh()
                }))

                document.addEventListener('keydown', (event) => {
                    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                        event.preventDefault()
                        if (! save.disabled) save.click()
                    }
                })

                addEventListener('beforeunload', (event) => {
                    if (! isLeaving && changed().length) event.preventDefault()
                })

                document.getElementById('cancel').addEventListener('click', () => { isLeaving = true })

                save.addEventListener('click', async () => {
                    save.disabled = true
                    showErrors([])
                    status.textContent = 'Menyimpan…'

                    try {
                        const response = await fetch(@js(route('rochi.print.update', ['type' => $letter->type, 'id' => $letter->record->id])), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ hash: @js($letter->hash()), changes: changed().map((field) => ({ key: field.dataset.edit, value: read(field) })) }),
                        })
                        const result = await response.json().catch(() => ({}))

                        if (response.ok) {
                            isLeaving = true
                            location.href = result.url

                            return
                        }

                        refresh()
                        showErrors(result.errors ? Object.values(result.errors).flat() : [response.status === 419 ? 'Sesi sudah habis. Salin perubahan Anda, lalu muat ulang halaman ini.' : result.message || 'Perubahan gagal disimpan. Coba lagi.'])
                        const wrong = fields.filter((field) => result.errors?.[field.dataset.edit])
                        wrong.forEach((field) => field.setAttribute('aria-invalid', 'true'))
                        wrong[0]?.focus()
                    } catch {
                        refresh()
                        showErrors(['Server tidak bisa dihubungi. Coba lagi sebentar.'])
                    }
                })
            })()
        </script>
    @elseif (! $isPreview)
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
    @endif
</body>
</html>
