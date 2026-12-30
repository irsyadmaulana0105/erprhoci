<?php

namespace App\Filament\Company\Pages\Rochi;

use App\Enums\Rochi\LeaveStatus;
use App\Enums\Rochi\MemberType;
use App\Enums\Rochi\PortalApp;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\Rochi\LeaveRequest;
use App\Models\User;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttendanceService;
use App\Services\Rochi\AttendanceTable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

abstract class AttendanceRecap extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $view = 'filament.company.rochi.attendance-recap';

    abstract public static function memberType(): MemberType;

    public static function canAccess(): bool
    {
        return AppAccess::allows(PortalApp::Attendance) && auth()->user()->hasCompanyRole(Filament::getTenant(), 'admin');
    }

    public static function getNavigationLabel(): string
    {
        return static::memberType()->getLabel();
    }

    public function getTitle(): string
    {
        return 'Rekap ' . static::memberType()->getLabel();
    }

    public function table(Table $table): Table
    {
        $type = static::memberType();

        return AttendanceTable::configure($table, showsNames: true, showsJournal: $type === MemberType::Intern)
            ->query(static fn () => Attendance::query()->with(['user', 'company'])->where('member_type', $type))
            ->pushFilters([
                SelectFilter::make('user_id')
                    ->label('Nama')
                    ->options(static fn () => Filament::getTenant()->allUsers()->pluck('name', 'id')),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('record')
                ->label('Tambah absen')
                ->visible(static fn () => AppAccess::isSuperadmin())
                ->modalHeading('Tambah absen yang terlewat')
                ->modalDescription('Untuk orang yang lupa atau tidak bisa absen masuk. Kalau absen masuknya sudah ada, pakai Koreksi jam di tabel.')
                ->modalSubmitActionLabel('Simpan absen')
                ->form([
                    Select::make('user_id')->label('Nama')->options(fn () => $this->members()->sort())->in(fn () => $this->members()->keys()->all())->searchable()->required(),
                    ...AttendanceTable::timeFields('Misalnya HP tertinggal di rumah'),
                ])
                ->action(static function (array $data, AttendanceService $service, Action $action) {
                    try {
                        $service->record(auth()->user(), User::findOrFail($data['user_id']), static::memberType(), Carbon::parse($data['in_at']), $data['out_at'] ? Carbon::parse($data['out_at']) : null, $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();
                    }

                    Notification::make()->success()->title('Absen ditambahkan')->send();
                }),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function members(): Collection
    {
        return Employeeship::query()
            ->with('user')
            ->whereBelongsTo(Filament::getTenant())
            ->where('member_type', static::memberType())
            ->whereJsonContains('apps', PortalApp::Attendance->value)
            ->get()
            ->pluck('user.name', 'user_id');
    }

    protected function getViewData(): array
    {
        $members = $this->members();

        $present = Attendance::query()->counted()->whereDate('date', company_today()->toDateString())->pluck('user_id');

        $today = company_today()->toDateString();
        $away = LeaveRequest::query()->away()->where('status', LeaveStatus::Approved)->touching($today, $today)->pluck('user_id');

        return [
            'away' => $members->except($present->all())->only($away->all())->sort()->values(),
            'label' => static::memberType()->getLabel(),
            'total' => $members->count(),
            'missing' => $members->except([...$present->all(), ...$away->all()])->sort()->values(),
        ];
    }
}
