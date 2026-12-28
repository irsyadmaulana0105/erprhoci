@php($minute = round(($now->hour * 60 + $now->minute) / 14.4, 2))
{{-- Garis 24 jam: batang untuk jam kerja, garis tegak untuk jam sekarang. --}}
<div class="portal-line" aria-hidden="true" wire:key="line-{{ $day['in'] }}-{{ $day['out'] }}">
    @if ($day['from'] !== null)
        <span class="portal-line-work" style="left: {{ $day['from'] }}%; width: {{ max(0, ($day['until'] ?? $minute) - $day['from']) }}%" x-bind:style="{ left: '{{ $day['from'] }}%', width: Math.max(0, ({{ $day['until'] ?? 'now' }}) - {{ $day['from'] }}) + '%' }"></span>
    @endif
    <span class="portal-line-now" style="left: {{ $minute }}%" x-bind:style="{ left: now + '%' }"></span>
</div>
<div class="portal-hours" aria-hidden="true"><span>00</span><span>06</span><span>12</span><span>18</span><span>24</span></div>
