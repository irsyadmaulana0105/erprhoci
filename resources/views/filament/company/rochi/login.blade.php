@php
    use App\Enums\Rochi\PortalApp;
    use App\Support\PortalTheme;
@endphp

<div class="login">
    <section class="login-about" aria-labelledby="login-title">
        <div class="login-cover">
        @if ($logo)
            <img class="login-logo" src="{{ $logo }}" alt="{{ PortalTheme::brandName() }}" width="163" height="60">
        @else
            <p class="login-brand">{{ PortalTheme::brandName() }}</p>
        @endif
        </div>
        <div class="login-text">
        <p id="login-title" class="login-title">Satu akun untuk semua aplikasi kerja</p>
        <ul class="login-apps">
            @foreach (PortalApp::cases() as $app)
                <li>
                    <strong>{{ $app->getLabel() }}</strong>
                    <span>{{ $app->getDescription() }}</span>
                </li>
            @endforeach
        </ul>
        </div>
    </section>

    <main class="login-main">
        <div class="login-card">
            <h1>{{ $this->getHeading() }}</h1>
            <p>Belum punya akun? Minta ke superadmin.</p>

            <x-filament-panels::form wire:submit="authenticate">
                {{ $this->form }}

                <x-filament-panels::form.actions :actions="$this->getCachedFormActions()" :full-width="$this->hasFullWidthFormActions()" />
            </x-filament-panels::form>

            <div class="login-help">
                {{ $this->forgotPasswordAction }}
                @if ($isPublic)
                    <a href="{{ route('portal.home') }}">Lihat company profile</a>
                @endif
            </div>
        </div>

        <x-filament-actions::modals />
    </main>
</div>
