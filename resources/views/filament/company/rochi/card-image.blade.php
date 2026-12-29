{
    busy: false,
    problem: '',
    {{-- Gambar dimuat dari alamat yang sedang dibuka, karena gambar dari alamat lain membuat kartunya tidak bisa disimpan. --}}
    load(image) {
        return new Promise((resolve, reject) => {
            const copy = new Image()
            copy.onload = () => resolve(copy)
            copy.onerror = reject
            copy.src = image.src.startsWith('data:') ? image.src : new URL(image.src).pathname
        })
    },
    async download() {
        this.busy = true
        this.problem = ''
        try {
            await document.fonts.ready
            const card = this.$refs.card
            const [width, height, scale] = [856, 540, 2]
            const canvas = document.createElement('canvas')
            canvas.width = width * scale
            canvas.height = height * scale
            const pen = canvas.getContext('2d')
            pen.scale(scale, scale)
            pen.textBaseline = 'top'
            const text = (value, x, y, room, size, weight, color) => {
                pen.fillStyle = color
                do { pen.font = `${weight} ${size}px Inter, sans-serif` } while (pen.measureText(value).width > room && --size > 14)
                pen.fillText(value, x, y, room)
                return size
            }
            pen.fillStyle = '#ffffff'
            pen.fillRect(0, 0, width, height)
            pen.fillStyle = '#0a1a2f'
            pen.fillRect(0, 0, width, 128)

            let left = 40
            const logo = card.querySelector('.id-logo img')
            if (logo) {
                const image = await this.load(logo)
                const ratio = Math.min(190 / image.naturalWidth, 64 / image.naturalHeight)
                const [w, h] = [image.naturalWidth * ratio, image.naturalHeight * ratio]
                pen.fillStyle = '#ffffff'
                pen.fillRect(left, 24, w + 16, 80)
                pen.drawImage(image, left + 8, 64 - h / 2, w, h)
                left += w + 40
            }
            text(card.querySelector('header > span:last-child').textContent.trim(), left, 48, width - left - 40, 32, 600, '#f7f9fb')

            const photo = card.querySelector('img.id-photo')
            if (photo) {
                const image = await this.load(photo)
                const ratio = Math.max(230 / image.naturalWidth, 300 / image.naturalHeight)
                const [w, h] = [230 / ratio, 300 / ratio]
                pen.drawImage(image, (image.naturalWidth - w) / 2, (image.naturalHeight - h) / 2, w, h, 40, 180, 230, 300)
            }
            const start = photo ? 310 : 40
            text(card.querySelector('h2').textContent.trim(), start, 184, width - start - 40, 44, 700, '#0a1a2f')
            card.querySelectorAll('dl > div').forEach((row, index) => {
                text(row.querySelector('dt').textContent.trim(), start, 262 + index * 76, width - start - 40, 20, 400, '#475a6b')
                text(row.querySelector('dd').textContent.trim(), start, 287 + index * 76, width - start - 40, 28, 600, '#0a1a2f')
            })

            const link = document.createElement('a')
            link.download = 'kartu-identitas.png'
            link.href = canvas.toDataURL('image/png')
            link.click()
        } catch {
            this.problem = 'Gambar kartu belum bisa dibuat. Muat ulang halaman ini, atau pakai Cetak kartu.'
        } finally {
            this.busy = false
        }
    },
}
