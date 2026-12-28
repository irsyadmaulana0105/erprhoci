<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Services\Rochi\AttentionItem;
use App\Services\Rochi\AttentionService;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendReminders extends Command
{
    protected $signature = 'rochi:send-reminders';

    protected $description = 'Kirim notifikasi untuk dokumen, tugas, dan pengingat yang jatuh tempo';

    public function handle(AttentionService $attention): int
    {
        $sent = 0;
        $failed = false;

        Company::query()->each(function (Company $company) use ($attention, &$sent, &$failed) {
            $hour = now(CompanySettingsService::getDefaultTimezone($company->id))->hour;

            $items = $attention->dueReminders($company)
                ->when($hour >= config('portal.reminders.send_from_hour'), fn ($items) => $items->concat($attention->documentItems($company)));

            foreach ($items as $item) {
                try {
                    $sent += $this->deliver($company, $item) ? 1 : 0;
                } catch (Throwable $exception) {
                    report($exception);
                    $failed = true;
                }
            }
        });

        $this->info("{$sent} pengingat dikirim.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function deliver(Company $company, AttentionItem $item): bool
    {
        // Catatan pengiriman dan notifikasinya satu transaksi: gagal kirim berarti dicoba lagi.
        return DB::transaction(function () use ($company, $item) {
            $isNew = DB::table('reminder_deliveries')->insertOrIgnore([
                'company_id' => $company->id,
                'key' => $item->key(),
                'sent_at' => now(),
            ]);

            if (! $isNew) {
                return false;
            }

            $message = Notification::make()
                ->title("{$item->label}: {$item->title}")
                ->body($item->isLate ? "Terlambat. {$item->detail}" : $item->detail)
                ->status($item->isLate ? 'danger' : 'warning')
                ->actions([Action::make('open')->label('Buka')->url($item->url)->markAsRead()])
                ->getDatabaseMessage();

            $company->allUsers()
                ->when($item->userId, static fn ($users) => $users->where('id', $item->userId))
                ->filter(static fn (User $user) => AppAccess::matches(AppAccess::appsFor($user, $company), $item->apps()))
                ->each(static fn (User $user) => $user->notifications()->create([
                    'id' => (string) str()->uuid(),
                    'type' => \Filament\Notifications\DatabaseNotification::class,
                    'company_id' => $company->id,
                    'data' => $message,
                ]));

            return true;
        });
    }
}
