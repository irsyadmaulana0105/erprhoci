<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Enums\Rochi\PortalApp;
use App\Models\Company;
use App\Models\Rochi\EmployeeSetting;
use App\Services\Rochi\AppAccess;
use Filament\Facades\Filament;
use Filament\Pages\Page;

/**
 * Halaman di Aplikasi karyawan. Isinya milik orang yang sedang masuk, kecuali halaman untuk admin dan superadmin.
 */
abstract class EmployeePage extends Page
{
    public static function feature(): ?EmployeeFeature
    {
        return null;
    }

    public static function canAccess(): bool
    {
        return AppAccess::allows(PortalApp::Attendance) && self::isTurnedOn();
    }

    protected static function isTurnedOn(): bool
    {
        $feature = static::feature();

        return $feature === null || EmployeeSetting::allows($feature);
    }

    protected static function isSuperadmin(): bool
    {
        $company = Filament::getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }
}
