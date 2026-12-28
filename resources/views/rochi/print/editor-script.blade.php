<script>
    (() => {
        const $ = (id) => document.getElementById(id)
        const paper = document.querySelector('.paper')
        const body = paper.querySelector('.items tbody')
        const fields = () => [...paper.querySelectorAll('[data-edit]')]
        const rows = () => [...body.querySelectorAll('tr[data-row]')]
        const rowOrder = () => rows().map((row) => row.dataset.row)

        const read = (field) => {
            const text = (field.value ?? field.innerText).replace(/\u00a0/g, ' ').replace(/\r/g, '')

            return ('single' in field.dataset ? text.replace(/\s*\n\s*/g, ' ') : text).trim()
        }

        const original = new Map(fields().map((field) => [field.dataset.edit, read(field)]))
        const originalOrder = rowOrder().join()
        const changed = () => fields().filter((field) => read(field) !== original.get(field.dataset.edit))
        const hasNewOrder = () => rowOrder().join() !== originalOrder
        const isDirty = () => hasNewOrder() || changed().length > 0

        const past = []
        const future = []
        const known = new WeakMap()
        const content = (field) => (field.isContentEditable ? field.innerHTML : field.value)
        const status = $('status')
        const errors = $('errors')
        let currentRow = null
        let newRows = 0
        let isSaving = false
        let isLeaving = false

        const refresh = () => {
            const isChanged = isDirty()
            const list = rows()
            const position = list.indexOf(currentRow)
            $('save').disabled = ! isChanged || isSaving
            $('undo').disabled = past.length === 0
            $('redo').disabled = future.length === 0
            $('delete-row').disabled = position < 0 || list.length < 2
            $('delete-row').textContent = position < 0 ? 'Hapus baris' : `Hapus baris ${position + 1}`
            document.body.classList.toggle('stale', hasNewOrder() || changed().some((field) => /\.(quantity|price)$/.test(field.dataset.edit)))
            list.forEach((row, index) => {
                row.querySelector('[data-number]').textContent = index + 1
                row.classList.toggle('current', row === currentRow)
            })
            if (! isSaving) status.textContent = isChanged ? 'Ada perubahan yang belum disimpan.' : 'Klik tulisan mana pun di surat, lalu ketik.'
        }

        const showErrors = (messages) => {
            errors.replaceChildren(...messages.map((message) => Object.assign(document.createElement('p'), { textContent: message })))
            errors.hidden = messages.length === 0
        }

        const focusEnd = (field) => {
            field.focus()
            if (! field.isContentEditable) return
            getSelection().selectAllChildren(field)
            getSelection().collapseToEnd()
        }

        const showDate = (field) => {
            if (field.type === 'date') field.previousElementSibling.textContent = field.value ? new Date(`${field.value}T00:00`).toLocaleDateString('id-ID', { dateStyle: 'long' }) : ''
        }

        const remember = (entry) => {
            past.push(entry)
            future.length = 0
        }

        const setRows = (list) => {
            rows().forEach((row) => row.remove())
            body.prepend(...list)
            if (! list.includes(currentRow)) currentRow = null
            refresh()
        }

        const travel = (from, to, side) => {
            const entry = from.pop()
            if (! entry) return
            to.push(entry)

            if (entry.rows) {
                setRows(entry.rows[side])

                return
            }

            if (entry.field.isContentEditable) entry.field.innerHTML = entry[side]
            else entry.field.value = entry[side]

            known.set(entry.field, entry[side])
            entry.time = 0
            showDate(entry.field)
            focusEnd(entry.field)
            refresh()
        }

        const undo = () => travel(past, future, 'before')
        const redo = () => travel(future, past, 'after')

        const addRow = () => {
            const id = `n${++newRows}`
            const row = $('new-row').content.querySelector('tr').cloneNode(true)
            row.dataset.row = id
            row.querySelectorAll('[data-edit]').forEach((field) => { field.dataset.edit = field.dataset.edit.replace('.new.', `.${id}.`) })
            const before = rows()
            const after = [...before]
            after.splice(currentRow ? before.indexOf(currentRow) + 1 : before.length, 0, row)
            remember({ rows: { before, after } })
            currentRow = row
            setRows(after)
            row.querySelector('[data-edit$=".name"]').focus()
        }

        const deleteRow = () => {
            const before = rows()
            const position = before.indexOf(currentRow)
            const after = before.filter((row) => row !== currentRow)
            if (position < 0 || ! after.length) return
            remember({ rows: { before, after } })
            currentRow = after[Math.min(position, after.length - 1)]
            setRows(after)
            focusEnd(currentRow.querySelector('[data-edit$=".name"]'))
        }

        paper.addEventListener('focusin', ({ target }) => {
            currentRow = target.closest('tr[data-row]')
            if (target.dataset.edit) known.set(target, content(target))
            refresh()
        })

        paper.addEventListener('input', ({ target: field, timeStamp }) => {
            if (! field.dataset.edit) return
            field.removeAttribute('aria-invalid')
            // Browser meninggalkan <br> di isian yang sudah kosong, sehingga petunjuknya tidak muncul.
            if (field.isContentEditable && read(field) === '') field.replaceChildren()
            showDate(field)

            const after = content(field)
            const last = past.at(-1)

            // Ketikan yang beruntun diurungkan sekaligus, bukan huruf demi huruf.
            if (last?.field === field && timeStamp - last.time < 1000) {
                Object.assign(last, { after, time: timeStamp })
                future.length = 0
            } else {
                remember({ field, before: known.get(field), after, time: timeStamp })
            }

            known.set(field, after)
            refresh()
        })

        paper.addEventListener('click', ({ target }) => {
            if (target.type === 'date') target.showPicker?.()
        })

        document.addEventListener('keydown', (event) => {
            const key = event.key.toLowerCase()

            if (event.ctrlKey || event.metaKey) {
                const action = { s: () => $('save').click(), z: event.shiftKey ? redo : undo, y: redo }[key]

                if (action) {
                    event.preventDefault()
                    action()
                }

                return
            }

            if (key === 'enter' && ! event.isComposing && 'single' in (event.target.dataset ?? {})) {
                event.preventDefault()
                const all = fields()
                const isLastCell = event.target.dataset.edit.endsWith('.price') && currentRow === rows().at(-1)
                isLastCell ? addRow() : all[all.indexOf(event.target) + 1]?.focus()
            }
        })

        document.querySelectorAll('[data-leave]').forEach((link) => link.addEventListener('click', (event) => {
            if (! isDirty()) return
            event.preventDefault()
            showErrors(['Simpan dulu perubahannya, lalu tekan lagi.'])
        }))

        addEventListener('beforeunload', (event) => {
            if (! isLeaving && isDirty()) event.preventDefault()
        })

        $('undo').addEventListener('click', undo)
        $('redo').addEventListener('click', redo)
        $('add-row').addEventListener('click', addRow)
        $('delete-row').addEventListener('click', deleteRow)

        $('save').addEventListener('click', async () => {
            if (isSaving || ! isDirty()) return
            isSaving = true
            refresh()
            showErrors([])
            status.textContent = 'Menyimpan…'

            const finish = (messages, wrong = {}) => {
                isSaving = false
                refresh()
                showErrors(messages)
                const marked = fields().filter((field) => wrong[field.dataset.edit])
                marked.forEach((field) => field.setAttribute('aria-invalid', 'true'))
                marked[0]?.focus()
            }

            try {
                const response = await fetch(@js(route('rochi.print.update', ['type' => $letter->type, 'id' => $letter->record->id])), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({
                        hash: @js($letter->hash()),
                        changes: changed().map((field) => ({ key: field.dataset.edit, value: read(field) })),
                        rows: hasNewOrder() ? rowOrder() : null,
                    }),
                })
                const result = await response.json().catch(() => ({}))

                if (response.ok) {
                    isLeaving = true
                    sessionStorage.setItem('letter-saved', '1')
                    if (parent !== window) parent.Livewire?.dispatch('refresh')
                    location.reload()

                    return
                }

                finish(result.errors ? Object.values(result.errors).flat() : [response.status === 419 ? 'Sesi sudah habis. Salin perubahan Anda, lalu muat ulang halaman ini.' : result.message || 'Perubahan gagal disimpan. Coba lagi.'], result.errors)
            } catch {
                finish(['Server tidak bisa dihubungi. Coba lagi sebentar.'])
            }
        })

        refresh()

        if (sessionStorage.getItem('letter-saved')) {
            sessionStorage.removeItem('letter-saved')
            status.textContent = 'Perubahan tersimpan.'
        }
    })()
</script>
