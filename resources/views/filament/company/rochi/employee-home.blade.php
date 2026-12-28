@php
    use App\Enums\Rochi\MemberType;
    use App\Filament\Company\Pages\Rochi\AttendanceHistory;
    use App\Filament\Company\Pages\Rochi\IdentityCard;
    use App\Filament\Company\Pages\Rochi\LeaveRequests;
    use App\Filament\Company\Pages\Rochi\MyTasks;
    use App\Filament\Company\Pages\Rochi\Reimbursements;
@endphp

<x-filament-panels::page>
    <div class="portal" x-data="@include('filament.company.rochi.clock-data')">
        <header class="portal-top">
            <div>
                <h1>{{ $greeting }}</h1>
                <p>{{ $now->locale('id')->translatedFormat('l, j F Y') }}, {{ $type->getLabel() }}</p>
            </div>
            <p class="portal-clock"><span class="sr-only">Pukul </span><span wire:ignore x-text="clock">{{ $now->format('H:i') }}</span></p>
        </header>

        @include('filament.company.rochi.shift-card')

        <div class="portal-tiles">
            @if (MyTasks::canAccess())
                <a class="portal-tile" href="{{ MyTasks::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-6 w-6" /></span>
                    <span class="portal-tile-text">
                        <span class="portal-tile-name">Tugas saya</span>
                        <strong>{{ $taskCount }}</strong>
                        <span class="portal-small">{{ $lateTaskCount ? "belum selesai, {$lateTaskCount} terlambat" : 'belum selesai' }}</span>
                    </span>
                    <span class="portal-open">Buka tugas</span>
                </a>
            @endif
            <a class="portal-tile" href="{{ AttendanceHistory::getUrl() }}">
                <span class="portal-icon"><x-filament::icon icon="heroicon-o-calendar-days" class="h-6 w-6" /></span>
                <span class="portal-tile-text">
                    <span class="portal-tile-name">Riwayat absen</span>
                    <strong>{{ $daysPresent }} hari</strong>
                    <span class="portal-small">hadir bulan ini, {{ $hours }}</span>
                </span>
                <span class="portal-open">Buka riwayat</span>
            </a>
            @if (LeaveRequests::canAccess())
                <a class="portal-tile" href="{{ LeaveRequests::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-o-calendar" class="h-6 w-6" /></span>
                    <span class="portal-tile-text">
                        <span class="portal-tile-name">Sakit, izin, dan cuti</span>
                        <strong>{{ $pendingLeaves }}</strong>
                        <span class="portal-small">menunggu persetujuan</span>
                    </span>
                    <span class="portal-open">Buka pengajuan</span>
                </a>
            @endif
            @if (Reimbursements::canAccess())
                <a class="portal-tile" href="{{ Reimbursements::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-o-receipt-percent" class="h-6 w-6" /></span>
                    <span class="portal-tile-text">
                        <span class="portal-tile-name">Reimburse</span>
                        <strong>{{ $waitingCount }}</strong>
                        <span class="portal-small">{{ $waitingCount ? "menunggu dibayar, {$waitingTotal}" : 'menunggu dibayar' }}</span>
                    </span>
                    <span class="portal-open">Buka reimburse</span>
                </a>
            @endif
            @if (IdentityCard::canAccess())
                <a class="portal-tile" href="{{ IdentityCard::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-o-identification" class="h-6 w-6" /></span>
                    <span class="portal-tile-text">
                        <span class="portal-tile-name">Kartu identitas</span>
                        <span class="portal-small">Lihat, unduh, atau cetak</span>
                    </span>
                    <span class="portal-open">Buka kartu</span>
                </a>
            @endif
        </div>
    </div>
</x-filament-panels::page>
