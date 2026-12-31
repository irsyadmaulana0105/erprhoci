<span class="cash-totals flex flex-wrap gap-x-10 gap-y-3">
    @foreach ($totals as $label => $total)
        <span class="block">
            <span class="block text-sm text-gray-700 dark:text-gray-300">{{ $label }}</span>
            <span class="block text-lg font-semibold tabular-nums text-gray-950 dark:text-white">{{ $total }}</span>
        </span>
    @endforeach
</span>
