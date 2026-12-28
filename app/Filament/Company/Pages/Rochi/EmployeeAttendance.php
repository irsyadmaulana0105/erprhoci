<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;

class EmployeeAttendance extends AttendanceRecap
{
    protected static ?string $slug = 'karyawan/rekap-karyawan';

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    public static function memberType(): MemberType
    {
        return MemberType::Employee;
    }
}
