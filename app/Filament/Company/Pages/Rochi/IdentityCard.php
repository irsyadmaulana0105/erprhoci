<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\EmployeeFeature;
use App\Models\Employeeship;
use App\Services\Rochi\AttendanceService;
use Filament\Facades\Filament;

class IdentityCard extends EmployeePage
{
    protected static ?string $slug = 'karyawan/kartu-identitas';

    protected static ?string $title = 'Kartu identitas';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static string $view = 'filament.company.rochi.identity-card';

    public static function feature(): EmployeeFeature
    {
        return EmployeeFeature::IdentityCard;
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $company = Filament::getTenant();
        $member = Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($user)->first();

        return [
            'company' => $company,
            'logo' => $company->profile?->logo_url,
            'user' => $user,
            'photo' => $user->profile_photo_path ? $user->profile_photo_url : null,
            'rows' => array_filter([
                'Jabatan' => $member?->job_title ?? ($user->ownsCompany($company) ? 'Superadmin' : null),
                'Status' => $member ? AttendanceService::typeOf($user)->getLabel() : null,
                'Nomor' => $member?->employee_number,
            ]),
            'isIncomplete' => $member && (blank($member->job_title) || blank($member->employee_number)),
        ];
    }
}
