<?php

namespace App\Services\Rochi;

use App\Enums\Accounting\EstimateStatus;
use App\Enums\Rochi\DeliveryNoteStatus;
use App\Enums\Rochi\ProjectStatus;
use App\Enums\Rochi\PurchaseOrderStatus;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Rochi\ReminderResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Accounting\Estimate;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\ProjectTask;
use App\Models\Rochi\PurchaseOrder;
use App\Models\Rochi\Reminder;
use App\Scopes\CurrentCompanyScope;
use App\Services\CompanySettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Satu sumber untuk halaman Ringkasan dan notifikasi, supaya isinya selalu sama.
 */
class AttentionService
{
    /**
     * @return Collection<int, AttentionItem>
     */
    public function documentItems(Company $company): Collection
    {
        $today = CarbonImmutable::parse(today(CompanySettingsService::getDefaultTimezone($company->id))->toDateString());
        $until = $today->addDays(config('portal.reminders.days_before'))->toDateString();
        $confirmBefore = $today->subDays(config('portal.reminders.days_until_delivery_confirmation'))->toDateString();

        return collect()
            ->concat(
                $this->query(Estimate::class, $company)
                    ->with(['client' => $this->unscoped(...)])
                    ->whereIn('status', [EstimateStatus::Unsent, EstimateStatus::Sent, EstimateStatus::Viewed])
                    ->where('expiration_date', '<=', $until)
                    ->get()
                    ->map(fn (Estimate $estimate) => $this->item(
                        'estimate',
                        $estimate->id,
                        'Penawaran',
                        "{$estimate->estimate_number} {$estimate->client?->name}",
                        'Masa berlaku habis',
                        $estimate->expiration_date,
                        $today,
                        EstimateResource::getUrl('view', ['record' => $estimate->id], false, 'company', $company),
                    ))
            )
            ->concat(
                $this->query(PurchaseOrder::class, $company)
                    ->with(['vendor' => $this->unscoped(...)])
                    ->where('status', PurchaseOrderStatus::Sent)
                    ->where('expected_date', '<=', $until)
                    ->get()
                    ->map(fn (PurchaseOrder $order) => $this->item(
                        'purchase_order',
                        $order->id,
                        'PO',
                        "{$order->number} {$order->vendor?->name}",
                        'Barang dijadwalkan tiba',
                        $order->expected_date,
                        $today,
                        PurchaseOrderResource::getUrl('view', ['record' => $order->id], false, 'company', $company),
                    ))
            )
            ->concat(
                $this->query(DeliveryNote::class, $company)
                    ->with(['client' => $this->unscoped(...)])
                    ->where('status', DeliveryNoteStatus::Sent)
                    ->where('date', '<=', $confirmBefore)
                    ->get()
                    ->map(fn (DeliveryNote $note) => $this->item(
                        'delivery_note',
                        $note->id,
                        'Surat jalan',
                        "{$note->number} {$note->client?->name}",
                        'Belum dikonfirmasi diterima, dikirim',
                        $note->date,
                        $today,
                        DeliveryNoteResource::getUrl('view', ['record' => $note->id], false, 'company', $company),
                    ))
            )
            ->concat(
                $this->query(ProjectTask::class, $company)
                    ->with(['project' => $this->unscoped(...)])
                    ->where('progress', '<', 100)
                    ->where('end_date', '<=', $until)
                    ->whereHas('project', fn (Builder $query) => $this->unscoped($query)->whereIn('status', ProjectStatus::open()))
                    ->get()
                    ->map(fn (ProjectTask $task) => $this->item(
                        'project_task',
                        $task->id,
                        'Tugas proyek',
                        "{$task->name}, {$task->project->name}",
                        "Selesai {$task->progress}%, target",
                        $task->end_date,
                        $today,
                        ProjectResource::getUrl('view', ['record' => $task->project_id], false, 'company', $company),
                    ))
            )
            ->sortBy(static fn (AttentionItem $item) => $item->date)
            ->values();
    }

    /**
     * @return Collection<int, AttentionItem>
     */
    public function dueReminders(Company $company): Collection
    {
        $timezone = CompanySettingsService::getDefaultTimezone($company->id);

        return $this->query(Reminder::class, $company)
            ->whereNull('done_at')
            ->where('remind_at', '<=', now())
            ->orderBy('remind_at')
            ->get()
            ->map(static fn (Reminder $reminder) => new AttentionItem(
                type: 'reminder',
                id: $reminder->id,
                label: 'Pengingat',
                title: $reminder->title,
                detail: $reminder->notes ?? $reminder->remind_at->timezone($timezone)->locale('id')->translatedFormat('j M Y, H:i'),
                date: $reminder->remind_at->toImmutable(),
                isLate: false,
                url: ReminderResource::getUrl('index', [], false, 'company', $company),
                userId: $reminder->user_id,
            ));
    }

    private function item(string $type, int $id, string $label, string $title, string $detail, CarbonInterface $date, CarbonImmutable $today, string $url): AttentionItem
    {
        $day = CarbonImmutable::parse($date->toDateString());

        return new AttentionItem($type, $id, $label, trim($title), "{$detail} {$day->locale('id')->translatedFormat('j M Y')}", $day, $day < $today, $url);
    }

    private function query(string $model, Company $company): Builder
    {
        return $this->unscoped($model::query())->where((new $model)->qualifyColumn('company_id'), $company->id);
    }

    private function unscoped($query)
    {
        return $query->withoutGlobalScope(CurrentCompanyScope::class);
    }
}
