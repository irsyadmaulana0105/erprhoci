@php
    use App\Enums\Rochi\PortalApp;
    use App\Support\PortalTheme;
@endphp

<div class="login">
    <section class="login-about" aria-labelledby="login-company">
        <p id="login-company" class="login-brand">{{ PortalTheme::brandName() }}</p>
        <div>
            <p class="login-title">Satu akun untuk semua aplikasi kerja</p>
            <dl class="login-apps">
                @foreach (PortalApp::cases() as $app)
                    <div>
                        <dt>{{ $app->getLabel() }}</dt>
                        <dd>{{ $app->getDescription() }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
        <p class="login-note">Aplikasi yang terbuka mengikuti akses akun Anda.</p>
    </section>

    <main class="login-main">
        <div class="login-card">
            <h1>{{ $this->getHeading() }}</h1>
            <p>Pakai email dan kata sandi dari superadmin.</p>

            <x-filament-panels::form wire:submit="authenticate">
                {{ $this->form }}

                <x-filament-panels::form.actions :actions="$this->getCachedFormActions()" :full-width="$this->hasFullWidthFormActions()" />
            </x-filament-panels::form>

            <p class="login-help">Lupa kata sandi? Minta superadmin menggantinya di menu Data karyawan.</p>
        </div>

        <x-filament-actions::modals />
    </main>
</div>
