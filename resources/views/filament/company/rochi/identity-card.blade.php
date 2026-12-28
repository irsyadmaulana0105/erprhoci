<x-filament-panels::page>
    <div class="portal" x-data="@include('filament.company.rochi.card-image')">
        <article x-ref="card" class="id-card" aria-label="Kartu identitas {{ $user->name }}">
            <header>
                @if ($logo)
                    <span class="id-logo"><img src="{{ $logo }}" alt="{{ $company->name }}" width="96" height="40"></span>
                @endif
                <span>{{ $company->name }}</span>
            </header>
            <div class="id-body">
                @if ($photo)
                    <img class="id-photo" src="{{ $photo }}" alt="Foto {{ $user->name }}" width="104" height="128">
                @else
                    <span class="id-photo id-no-photo">Belum ada foto</span>
                @endif
                <div>
                    <h2>{{ $user->name }}</h2>
                    <dl>
                        @foreach ($rows as $label => $value)
                            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </article>

        <div class="id-actions">
            <x-filament::button size="lg" x-on:click="download()" x-bind:disabled="busy">Unduh gambar</x-filament::button>
            <x-filament::button size="lg" color="gray" x-on:click="window.print()">Cetak kartu</x-filament::button>
            <x-filament::button size="lg" color="gray" tag="a" :href="\App\Filament\Company\Pages\Rochi\EmployeeProfile::getUrl()">{{ $photo ? 'Ganti foto' : 'Tambah foto' }}</x-filament::button>
        </div>
        <p role="alert" class="id-actions max-w-prose font-semibold" x-show="problem" x-cloak x-text="problem"></p>
        @if ($isIncomplete)
            <p class="id-actions max-w-prose text-gray-700 dark:text-gray-300">Jabatan atau nomor karyawan belum diisi. Superadmin mengisinya di menu Data karyawan, tombol Ubah.</p>
        @endif
    </div>
</x-filament-panels::page>
