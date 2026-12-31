<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Accounting\EstimateStatus;
use App\Enums\Rochi\CashType;
use App\Enums\Rochi\DeliveryNoteStatus;
use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\PortalApp;
use App\Enums\Rochi\ProjectStatus;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\LeaveRequest;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttentionItem;
use App\Services\Rochi\AttentionService;
use App\Services\Rochi\BackupStatus;
use App\Services\Rochi\GanttChart;
use App\Services\Rochi\TeamAttendance;
use App\Utilities\Currency\CurrencyAccessor;
use App\Utilities\Currency\CurrencyConverter;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Overview extends Page
{
    protected static ?string $slug = 'portal';

    protected static ?string $title = 'Menu portal';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static string $view = 'filament.company.rochi.overview';

    // Judulnya berupa salam di dalam halaman.
    public function getHeading(): string
    {
        return '';
    }

    protected function getViewData(): array
    {
        $attention = app(AttentionService::class);
        $company = Filament::getTenant();
        $user = auth()->user();
        $apps = AppAccess::appsFor($user, $company);
        $now = company_now();
        $isSuperadmin = $user->ownsCompany($company);
        $has = static fn (PortalApp $app) => in_array($app, $apps, true);

        $items = $attention->dueReminders($company)
            ->filter(static fn (AttentionItem $item) => $item->userId === null || $item->userId === $user->id)
            ->concat($attention->documentItems($company))
            ->filter(static fn (AttentionItem $item) => AppAccess::matches($apps, $item->apps()));

        return [
            'company' => $company,
            'isSuperadmin' => $isSuperadmin,
            'backup' => $isSuperadmin ? BackupStatus::current() : null,
            'apps' => $apps,
            'now' => $now,
            'greeting' => self::greeting(),
            'todo' => AppAccess::matches($apps, [PortalApp::Documents, PortalApp::Projects, PortalApp::Cash]) || LeaveApprovals::canAccess() ? $this->todo($items, $has(PortalApp::Cash)) : null,
            'daysBefore' => config('portal.reminders.days_before'),
            'documents' => $has(PortalApp::Documents) ? $this->documents() : [],
            'day' => $has(PortalApp::Attendance) ? app(AttendanceService::class)->day($user) : null,
            'team' => $isSuperadmin ? app(TeamAttendance::class)->week($company) : null,
            'schedule' => $isSuperadmin ? $this->schedule() : null,
            'present' => EmployeeAttendance::canAccess() ? Attendance::query()->counted()->whereDate('date', company_today()->toDateString())->count() : null,
            'cash' => $has(PortalApp::Cash) ? $this->cash() : null,
            'projects' => $has(PortalApp::Projects)
                ? Project::query()->with(['tasks', 'client'])->where('status', ProjectStatus::Active)->orderBy('end_date')->get()
                : collect(),
        ];
    }

    /**
     * Yang terlambat dulu, lalu yang menunggu keputusan, lalu yang segera jatuh tempo.
     *
     * @param  Collection<int, AttentionItem>  $items
     * @return Collection<int, array{title: string, detail: string, label: string, url: string, isLate: bool}>
     */
    private function todo(Collection $items, bool $holdsCash): Collection
    {
        [$late, $upcoming] = $items->map(static fn (AttentionItem $item) => ['title' => $item->title, 'detail' => $item->detail, 'label' => $item->label, 'url' => $item->url, 'isLate' => $item->isLate])->partition('isLate');
        $waiting = collect();

        if (LeaveApprovals::canAccess() && $count = LeaveRequest::query()->where('status', LeaveStatus::Pending)->whereNot('user_id', auth()->id())->count()) {
            $waiting->push(['title' => "{$count} pengajuan izin atau dinas luar", 'detail' => 'Menunggu disetujui atau ditolak', 'label' => 'Persetujuan', 'url' => LeaveApprovals::getUrl(), 'isLate' => false]);
        }

        if ($holdsCash && $total = (int) CashEntry::query()->awaitingPayment()->sum('amount')) {
            $waiting->push(['title' => 'Reimburse ' . self::money($total), 'detail' => 'Belum diganti ke karyawan', 'label' => 'Kas', 'url' => CashEntryResource::getUrl(), 'isLate' => false]);
        }

        return $late->concat($waiting)->concat($upcoming)->values();
    }

    private function schedule(): GanttChart
    {
        $projects = Project::query()->with(['tasks', 'client'])->whereNot('status', ProjectStatus::Completed)->orderBy('start_date')->get();

        return GanttChart::forProjects($projects, static fn (Project $project) => ProjectResource::getUrl('view', ['record' => $project]));
    }

    public static function greeting(): string
    {
        $hour = company_now()->hour;

        return match (true) {
            $hour >= 4 && $hour < 11 => 'Selamat pagi',
            $hour >= 11 && $hour < 15 => 'Selamat siang',
            $hour >= 15 && $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        } . ', ' . Str::before(auth()->user()->name, ' ');
    }

    /**
     * @return array<array{label: string, url: string, create: string, unsent: int, status: string}>
     */
    private function documents(): array
    {
        $count = static fn (string $model) => $model::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $status = static function ($counts, array $unsent, array $waiting, string $waitingFor): array {
            $draft = (int) $counts->only(array_column($unsent, 'value'))->sum();
            $parts = array_filter([
                'belum dikirim' => $draft,
                $waitingFor => $counts->only(array_column($waiting, 'value'))->sum(),
            ]);

            return [
                'unsent' => $draft,
                'status' => implode(', ', array_map(static fn (string $label, int $total) => "{$total} {$label}", array_keys($parts), $parts)) ?: 'Tidak ada yang tertunda',
            ];
        };

        return [
            [
                'label' => 'Penawaran',
                'url' => EstimateResource::getUrl(),
                'create' => EstimateResource::getUrl('create'),
                ...$status($count(Estimate::class), [EstimateStatus::Draft, EstimateStatus::Unsent], [EstimateStatus::Sent, EstimateStatus::Viewed], 'menunggu jawaban'),
            ],
            [
                'label' => 'PO',
                'url' => PurchaseOrderResource::getUrl(),
                'create' => PurchaseOrderResource::getUrl('create'),
                ...$status($count(PurchaseOrder::class), [PurchaseOrderStatus::Draft], [PurchaseOrderStatus::Sent], 'menunggu barang'),
            ],
            [
                'label' => 'Surat jalan',
                'url' => DeliveryNoteResource::getUrl(),
                'create' => DeliveryNoteResource::getUrl('create'),
                ...$status($count(DeliveryNote::class), [DeliveryNoteStatus::Draft], [DeliveryNoteStatus::Sent], 'belum dikonfirmasi'),
            ],
        ];
    }

    /**
     * Uang masuk dan keluar per bulan, enam bulan terakhir termasuk bulan ini.
     *
     * @return array{months: array<array{label: string, in: int, out: int}>, top: int, difference: int, unpaid: ?string}
     */
    private function cash(): array
    {
        $start = company_today()->startOfMonth()->subMonths(5);
        $sums = CashEntry::query()
            ->where('is_paid', true)
            ->whereBetween('date', [$start->toDateString(), company_today()->endOfMonth()->toDateString()])
            ->toBase()
            ->selectRaw("date_format(date, '%Y-%m') as month, type = ? as is_income, sum(amount) as total", [CashType::Income->value])
            ->groupBy('month', 'is_income')
            ->get();

        $months = array_map(static function (int $index) use ($start, $sums) {
            $month = $start->copy()->addMonths($index);
            $total = static fn (int $income) => (int) $sums->first(static fn ($row) => $row->month === $month->format('Y-m') && (int) $row->is_income === $income)?->total;

            return ['label' => $month->locale('id')->translatedFormat('M Y'), 'in' => $total(1), 'out' => $total(0)];
        }, range(0, 5));

        $current = $months[5];
        $unpaid = (int) CashEntry::query()->awaitingPayment()->sum('amount');

        return [
            'months' => $months,
            'top' => self::roundUp(max([...array_column($months, 'in'), ...array_column($months, 'out')])),
            'difference' => $current['in'] - $current['out'],
            'unpaid' => $unpaid ? self::money($unpaid) : null,
        ];
    }

    /**
     * Batas atas grafik: 1, 2, 5, atau 10 kali pangkat sepuluh.
     */
    private static function roundUp(int $value): int
    {
        if ($value <= 0) {
            return 0;
        }

        $base = 10 ** (strlen((string) $value) - 1);

        return $base * (int) collect([1, 2, 5, 10])->first(static fn (int $step) => $base * $step >= $value);
    }

    public static function money(int $cents): string
    {
        // Di layar, sen yang nol tidak ditulis. Surat dan kwitansi tetap menulisnya.
        return preg_replace('/,00$/', '', CurrencyConverter::formatCentsToMoney($cents, CurrencyAccessor::getDefaultCurrency()));
    }

    /**
     * Angka singkat untuk kartu dan sumbu grafik, misalnya 20,5 jt.
     */
    public static function shortMoney(int $cents): string
    {
        $amount = $cents / 100;

        foreach (['M' => 1_000_000_000, 'jt' => 1_000_000, 'rb' => 1_000] as $unit => $size) {
            if (abs($amount) >= $size) {
                return rtrim(rtrim(number_format($amount / $size, 1, ',', '.'), '0'), ',') . " {$unit}";
            }
        }

        return number_format($amount, 0, ',', '.');
    }
}
