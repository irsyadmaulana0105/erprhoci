@php
    use App\Enums\Rochi\PortalApp;
    use App\Filament\Company\Pages\Rochi\Overview;
    use App\Filament\Company\Pages\Rochi\Users;
    use App\Services\Rochi\AppAccess;

    $company = filament()->auth()->check() ? filament()->getTenant() : null;
@endphp

@if ($company)
    @php
        $names = [Overview::getSlug() => 'menu portal', Users::getSlug() => Users::getNavigationLabel()];

        foreach (AppAccess::appsFor(auth()->user(), $company) as $app) {
            $names[$app->path()] = $app->getLabel();
        }

        // Kosong untuk halaman di luar aplikasi, misalnya menu portal.
        $current = array_map(static fn (PortalApp $app) => $app->path(), AppAccess::appsForRoute(request()->route()));
    @endphp

    <div id="loading-screen" class="loading-screen" hidden>
        <div class="loading-lines" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
        <p role="status" data-loading-text></p>
        <div class="loading-slow" data-loading-slow hidden>
            <p>Lebih lama dari biasanya. Periksa sambungan internet atau Wi-Fi.</p>
            <button type="button" data-loading-cancel>Batal, tetap di sini</button>
        </div>
    </div>

    <script>
        (() => {
            const screen = document.getElementById('loading-screen');
            const slow = screen.querySelector('[data-loading-slow]');
            const names = @js($names);
            const section = (path) => path.split('/')[3] ?? '';
            const current = @js($current);
            const here = current.length ? current : [section(location.pathname)];
            let timer;

            const hide = () => {
                clearTimeout(timer);
                screen.hidden = slow.hidden = true;
                screen.querySelector('[data-loading-text]').textContent = '';
            };

            document.addEventListener('click', (event) => {
                const link = event.target.closest?.('a[href]');

                if (! link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.origin !== location.origin) return;

                const target = section(link.pathname);

                if (! link.pathname.startsWith('/company/') || ! Object.hasOwn(names, target) || here.includes(target)) return;

                screen.hidden = false;
                screen.querySelector('[data-loading-text]').textContent = `Membuka ${names[target]}`;
                timer = setTimeout(() => {
                    slow.hidden = false;
                    slow.querySelector('button').focus();
                }, 8000);
            });

            screen.querySelector('[data-loading-cancel]').addEventListener('click', () => {
                window.stop();
                hide();
            });

            // Tombol kembali bisa menampilkan halaman lama persis seperti saat ditinggalkan.
            window.addEventListener('pageshow', (event) => event.persisted && hide());
        })();
    </script>
@endif
