@if (filament()->getTenant())
    <div class="portal-foot">
        @unless (request()->routeIs(\App\Filament\Company\Pages\Rochi\Overview::getRouteName()))
            <a href="{{ \App\Filament\Company\Pages\Rochi\Overview::getUrl() }}" title="Ganti aplikasi">
                <x-filament::icon icon="heroicon-o-squares-2x2" class="h-5 w-5 shrink-0" />
                <span x-bind:class="$store.sidebar.isOpen || 'sr-only'">Ganti aplikasi</span>
            </a>
        @endunless
        <form method="post" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <button type="submit" title="Keluar">
                <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="h-5 w-5 shrink-0" />
                <span x-bind:class="$store.sidebar.isOpen || 'sr-only'">Keluar</span>
            </button>
        </form>
    </div>
@endif
