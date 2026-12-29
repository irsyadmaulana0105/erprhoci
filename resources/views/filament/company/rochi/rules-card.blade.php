@use('App\Filament\Company\Pages\Rochi')
{{-- Superadmin mengatur absen, bukan mengisinya. --}}
<section class="portal-card portal-shift" aria-labelledby="rules-heading">
    <h2 id="rules-heading">Aturan absen</h2>
    <dl class="portal-rules">
        @foreach (Rochi\EmployeeSettings::rules() as $label => $value)
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $value ?? 'Belum diatur' }}</dd>
            </div>
        @endforeach
    </dl>
    <a class="portal-button" href="{{ Rochi\EmployeeSettings::getUrl() }}">Atur jam absen</a>
    <p class="portal-rule-links">
        <a href="{{ Rochi\WorkPlaces::getUrl() }}">Lokasi absen</a>
        <a href="{{ Rochi\Holidays::getUrl() }}">Hari libur</a>
    </p>
</section>
