{
    offset: {{ $now->getTimestampMs() }} - Date.now(),
    clock: '{{ $now->format('H:i') }}',
    now: {{ round(($now->hour * 60 + $now->minute) / 14.4, 2) }},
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
}
