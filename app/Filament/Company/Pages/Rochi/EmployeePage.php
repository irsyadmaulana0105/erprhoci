<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Services\Rochi\AppAccess;
use Filament\Pages\Page;

/**
 * Halaman di Aplikasi karyawan. Isinya selalu milik orang yang sedang masuk.
 */
abstract class EmployeePage extends Page
{
    public static function canAccess(): bool
    {
        return AppAccess::allows(PortalApp::Attendance);
    }
}
