<?php

use App\Filament\Company\Resources\Rochi\ReminderResource\Pages\ManageReminders;
use App\Models\Company;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Models\Rochi\Reminder;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AttentionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->testCompany->locale()->update(['timezone' => 'Asia/Jakarta']);
    CompanySettingsService::invalidateSettings($this->testCompany->id);
    Carbon::setTestNow(Carbon::parse('2026-03-11 09:00', 'Asia/Jakarta')->utc());
});

afterEach(fn () => Carbon::setTestNow());

function sentOrder(string $expected, array $attributes = []): PurchaseOrder
{
    return PurchaseOrder::create(['date' => '2026-03-01', 'expected_date' => $expected, 'status' => 'sent', 'currency_code' => 'IDR', ...$attributes]);
}

it('collects only what is late or due soon', function () {
    sentOrder('2026-03-10', ['number' => 'PO-TELAT']);
    sentOrder('2026-03-14', ['number' => 'PO-SEGERA']);
    sentOrder('2026-03-15', ['number' => 'PO-NANTI']);
    sentOrder('2026-03-10', ['number' => 'PO-DRAF', 'status' => 'draft']);
    DeliveryNote::create(['number' => 'SJ-LAMA', 'date' => '2026-03-09', 'status' => 'sent']);
    DeliveryNote::create(['number' => 'SJ-BARU', 'date' => '2026-03-10', 'status' => 'sent']);
    $project = Project::create(['name' => 'Gudang', 'status' => 'on_hold', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31']);
    $project->tasks()->create(['name' => 'Ditunda', 'start_date' => '2026-03-01', 'end_date' => '2026-03-02']);

    $items = app(AttentionService::class)->documentItems($this->testCompany);

    expect($items->pluck('title')->all())->toBe(['SJ-LAMA', 'PO-TELAT', 'PO-SEGERA'])
        ->and($items->firstWhere('title', 'PO-TELAT')->isLate)->toBeTrue()
        ->and($items->firstWhere('title', 'PO-SEGERA')->isLate)->toBeFalse();
});

it('notifies once and again after the date changes', function () {
    $order = sentOrder('2026-03-12');

    $this->artisan('rochi:send-reminders')->assertSuccessful();
    $this->artisan('rochi:send-reminders')->assertSuccessful();

    $notification = $this->testUser->notifications()->sole();
    expect($notification->data['title'])->toContain($order->number)
        ->and($notification->company_id)->toBe($this->testCompany->id)
        ->and($notification->data['format'])->toBe('filament');

    $order->update(['expected_date' => '2026-03-13']);
    $this->artisan('rochi:send-reminders');

    expect($this->testUser->notifications()->count())->toBe(2);
});

it('waits for working hours before sending document reminders', function () {
    sentOrder('2026-03-12');
    Carbon::setTestNow(Carbon::parse('2026-03-11 06:00', 'Asia/Jakarta')->utc());

    $this->artisan('rochi:send-reminders');

    expect($this->testUser->notifications()->count())->toBe(0);
});

it('works without a session, as the scheduler runs it', function () {
    $order = sentOrder('2026-03-12');
    Reminder::create(['title' => 'Bayar listrik', 'remind_at' => now()->subMinute()]);
    auth()->logout();
    session()->flush();

    $this->artisan('rochi:send-reminders')->assertSuccessful();

    expect(DB::table('notifications')->where('company_id', $this->testCompany->id)->count())->toBe(2)
        ->and(DB::table('notifications')->pluck('data')->implode(' '))->toContain($order->number);
});

it('keeps reminders of other companies apart', function () {
    $other = Company::factory()->create(['user_id' => $this->testUser->id, 'personal_company' => false]);
    sentOrder('2026-03-12', ['company_id' => $other->id]);

    expect(app(AttentionService::class)->documentItems($this->testCompany))->toBeEmpty();
});

it('creates a reminder in company time and completes it', function () {
    livewire(ManageReminders::class)
        ->callAction('create', ['title' => 'Telepon klien', 'remind_at' => '2026-03-12 08:00'])
        ->assertHasNoActionErrors();

    $reminder = Reminder::sole();
    expect($reminder->remind_at->utc()->toDateTimeString())->toBe('2026-03-12 01:00:00');

    livewire(ManageReminders::class)->callTableAction('markAsDone', $reminder);
    expect($reminder->fresh()->done_at)->not->toBeNull();
});
