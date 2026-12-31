@php
    use App\Filament\Company\Pages\Rochi\AttendanceHistory;
    use App\Filament\Company\Pages\Rochi\IdentityCard;
    use App\Filament\Company\Pages\Rochi\LeaveApprovals;
    use App\Filament\Company\Pages\Rochi\LeaveRequests;
    use App\Filament\Company\Pages\Rochi\MyTasks;
    use App\Filament\Company\Pages\Rochi\Reimbursements;
@endphp

<x-filament-panels::page>
    <div class="portal" x-data="@include('filament.company.rochi.clock-data')">
        <header class="portal-top">
            <div>
                <h1>{{ $greeting }}</h1>
                <p>{{ $now->locale('id')->translatedFormat('l, j F Y') }}, {{ $role }}</p>
            </div>
            {{-- Untuk anggota lain, jamnya ada di kartu absen. --}}
            @if ($isSuperadmin)
                <p class="portal-clock"><span class="sr-only">Pukul </span><span wire:ignore x-text="clock">{{ $now->format('H:i') }}</span></p>
            @endif
        </header>

        @include($isSuperadmin ? 'filament.company.rochi.rules-card' : 'filament.company.rochi.clock-card')

        <nav class="portal-card portal-pages" aria-label="Halaman karyawan">
            @if (MyTasks::canAccess())
                <a class="portal-app" href="{{ MyTasks::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-clipboard-document-check" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Tugas saya</span><span class="portal-small">{{ $lateTaskCount ? "belum selesai, {$lateTaskCount} terlambat" : 'belum selesai' }}</span></span>
                    <strong>{{ $taskCount }}</strong>
                </a>
            @endif
            @if ($leavesToReview !== null)
                <a class="portal-app" href="{{ LeaveApprovals::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-check-badge" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Persetujuan izin</span><span class="portal-small">menunggu keputusan</span></span>
                    <strong>{{ $leavesToReview }}</strong>
                </a>
            @endif
            @if (! $isSuperadmin)
                <a class="portal-app" href="{{ AttendanceHistory::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-calendar-days" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Riwayat absen</span><span class="portal-small">hadir bulan ini, {{ $hours }}</span></span>
                    <strong>{{ $daysPresent }} hari</strong>
                </a>
            @endif
            @if (LeaveRequests::canAccess())
                <a class="portal-app" href="{{ LeaveRequests::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-calendar" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Izin dan dinas luar</span><span class="portal-small">menunggu persetujuan</span></span>
                    <strong>{{ $pendingLeaves }}</strong>
                </a>
            @endif
            @if (Reimbursements::canAccess())
                <a class="portal-app" href="{{ Reimbursements::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-receipt-percent" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Reimburse</span><span class="portal-small">{{ $waitingCount ? "menunggu dibayar, {$waitingTotal}" : 'menunggu dibayar' }}</span></span>
                    <strong>{{ $waitingCount }}</strong>
                </a>
            @endif
            @if (IdentityCard::canAccess())
                <a class="portal-app" href="{{ IdentityCard::getUrl() }}">
                    <span class="portal-icon"><x-filament::icon icon="heroicon-s-identification" class="h-6 w-6" /></span>
                    <span><span class="portal-app-name">Kartu identitas</span><span class="portal-small">Lihat, unduh, atau cetak</span></span>
                </a>
            @endif
        </nav>
    </div>
</x-filament-panels::page>
