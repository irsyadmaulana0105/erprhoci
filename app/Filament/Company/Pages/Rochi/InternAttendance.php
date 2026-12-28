<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;

class InternAttendance extends AttendanceRecap
{
    protected static ?string $slug = 'karyawan/rekap-magang';

    protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    public static function memberType(): MemberType
    {
        return MemberType::Intern;
    }
}
