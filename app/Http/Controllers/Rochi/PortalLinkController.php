<?php

namespace App\Http\Controllers\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class PortalLinkController extends Controller
{
    /**
     * Alamat lama dan penggantinya.
     */
    public const MOVED = [
        'ringkasan' => 'portal',
        'sales/estimates' => 'dokumen/penawaran',
        'sales/clients' => 'dokumen/klien',
        'purchases/vendors' => 'dokumen/pemasok',
        'purchase-orders' => 'dokumen/purchase-order',
        'delivery-notes' => 'dokumen/surat-jalan',
        'settings' => 'dokumen/pengaturan',
        'projects' => 'proyek',
        'reminders' => 'pengingat',
        'common/offerings' => 'katalog-website',
        // Yang lebih panjang harus lebih dulu.
        'absensi/karyawan' => 'karyawan/rekap-karyawan',
        'absensi/magang' => 'karyawan/rekap-magang',
        'absensi' => 'karyawan',
        'karyawan/absen' => 'karyawan',
    ];

    public function open(Request $request, string $app): RedirectResponse
    {
        $company = $request->user()->currentCompany;

        if (! $company) {
            return redirect('company');
        }

        if (in_array($app, ['absen', 'absensi'], true)) {
            return redirect(EmployeeHome::getUrl(panel: 'company', tenant: $company));
        }

        $target = Arr::first(PortalApp::cases(), static fn (PortalApp $case) => $case->path() === $app);

        return redirect($target?->getUrl($company) ?? Overview::getUrl(panel: 'company', tenant: $company));
    }

    public function moved(Request $request, int $company, string $path): RedirectResponse
    {
        $old = Arr::first(array_keys(self::MOVED), static fn (string $old) => $path === $old || str_starts_with($path, "{$old}/"));
        $query = $request->getQueryString();

        return redirect("company/{$company}/" . self::MOVED[$old] . Str::after($path, $old) . ($query ? "?{$query}" : ''));
    }
}
