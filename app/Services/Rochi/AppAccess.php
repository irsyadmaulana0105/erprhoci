<?php

namespace App\Services\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Pages\Rochi\AttendanceRecap;
use App\Filament\Company\Pages\Rochi\CompanyProfilePage;
use App\Filament\Company\Pages\Rochi\EmailSettings;
use App\Filament\Company\Pages\Rochi\EmployeePage;
use App\Filament\Company\Pages\Rochi\NewPassword;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Company\Pages\Rochi\WorkPlaces;
use App\Filament\Company\Resources\Common\OfferingResource;
use App\Filament\Company\Resources\Purchases\VendorResource;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Rochi\ReminderResource;
use App\Filament\Company\Resources\Sales\ClientResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Http\Controllers\Rochi\PrintController;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Controllers\RedirectToHomeController;
use Filament\Http\Controllers\RedirectToTenantController;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

class AppAccess
{
    /**
     * @return array<PortalApp>
     */
    public static function appsFor(User $user, Company $company): array
    {
        if ($user->ownsCompany($company)) {
            return PortalApp::cases();
        }

        $apps = Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($user)->first()?->apps ?? [];

        return array_values(array_filter(PortalApp::cases(), static fn (PortalApp $app) => in_array($app->value, $apps, true)));
    }

    /**
     * Cukup punya salah satu aplikasi yang disebut.
     */
    public static function allows(PortalApp ...$anyOf): bool
    {
        $user = auth()->user();
        $company = Filament::getTenant() ?? $user?->currentCompany;

        return $company instanceof Company && self::matches(self::appsFor($user, $company), $anyOf);
    }

    /**
     * @param  array<PortalApp>  $owned
     * @param  array<PortalApp>  $anyOf
     */
    public static function matches(array $owned, array $anyOf): bool
    {
        return array_filter($anyOf, static fn (PortalApp $app) => in_array($app, $owned, true)) !== [];
    }

    /**
     * Aplikasi yang membuka sebuah halaman. Kosong berarti terbuka untuk semua anggota.
     * Halaman yang tidak disebut masuk Dokumen, dan isForSuperadmin() menutupnya dari anggota.
     *
     * @return array<PortalApp>
     */
    public static function appsForRoute(?Route $route): array
    {
        $page = Str::before((string) $route?->getActionName(), '@');

        return match (true) {
            in_array($page, [Overview::class, NewPassword::class, Users::class, CompanyProfilePage::class, EmailSettings::class, RedirectToHomeController::class, RedirectToTenantController::class], true),
            // Dibatasi untuk superadmin di halamannya sendiri.
            str_starts_with($page, OfferingResource::class . '\\') => [],
            is_subclass_of($page, EmployeePage::class) || is_subclass_of($page, AttendanceRecap::class) || $page === WorkPlaces::class => [PortalApp::Attendance],
            str_starts_with($page, ProjectResource::class . '\\') => [PortalApp::Projects],
            str_starts_with($page, CashEntryResource::class . '\\') => [PortalApp::Cash],
            str_starts_with($page, ReminderResource::class . '\\') => [PortalApp::Documents, PortalApp::Projects],
            default => [PortalApp::Documents],
        };
    }

    /**
     * Pengaturan, akuntansi lama, dan halaman baru yang belum didaftarkan hanya untuk superadmin.
     */
    public static function isForSuperadmin(?Route $route): bool
    {
        $page = Str::before((string) $route?->getActionName(), '@');

        return self::appsForRoute($route) === [PortalApp::Documents]
            && $page !== PrintController::class
            && ! Str::startsWith($page, array_map(static fn (string $resource) => "{$resource}\\", [
                EstimateResource::class,
                DeliveryNoteResource::class,
                ClientResource::class,
                PurchaseOrderResource::class,
                VendorResource::class,
            ]));
    }

    public static function isSuperadmin(): bool
    {
        $user = auth()->user();
        $company = Filament::getTenant() ?? $user?->currentCompany;

        return $company instanceof Company && $user->ownsCompany($company);
    }
}
