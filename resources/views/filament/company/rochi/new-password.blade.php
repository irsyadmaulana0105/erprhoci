<main class="login-main min-h-screen">
    <div class="login-card shadow-sm">
        <h1>{{ $this->getTitle() }}</h1>
        <p>Halo {{ auth()->user()->name }}. Kata sandi dari superadmin hanya untuk masuk pertama kali. Buat kata sandi yang hanya Anda yang tahu.</p>

        <x-filament-panels::form wire:submit="save">
            {{ $this->form }}

            <x-filament::button type="submit" size="lg" class="w-full">Simpan dan lanjutkan</x-filament::button>
        </x-filament-panels::form>

        <form method="POST" action="{{ filament()->getLogoutUrl() }}" class="login-help">
            @csrf
            <button type="submit" class="min-h-11 text-sm font-medium text-primary-600 underline underline-offset-4 dark:text-primary-400">Keluar dari akun ini</button>
        </form>
    </div>
</main>
