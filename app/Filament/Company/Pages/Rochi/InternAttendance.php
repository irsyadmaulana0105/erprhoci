<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\MemberType;

class InternAttendance extends AttendanceRecap
{
    protected static ?string $slug = 'absensi/magang';

    protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    public static function memberType(): MemberType
    {
        return MemberType::Intern;
    }
}
