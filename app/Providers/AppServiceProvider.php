<?php

namespace App\Providers;

use App\Http\Responses\LoginRedirectResponse;
use App\Models\Export;
use App\Models\Import;
use App\Models\Notification;
use App\Models\Rochi\CashEntry;
use App\Models\Rochi\DeliveryNote;
use App\Models\Rochi\Project;
use App\Models\Rochi\PurchaseOrder;
use App\Models\Rochi\Reminder;
use App\Policies\RochiRecordPolicy;
use App\Services\DateRangeService;
use Filament\Actions\Exports\Models\Export as BaseExport;
use Filament\Actions\Imports\Models\Import as BaseImport;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Notifications\Livewire\Notifications;
use Filament\Support\Assets\Js;
use Filament\Support\Enums\Alignment;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DateRangeService::class);
        $this->app->singleton(LoginResponse::class, LoginRedirectResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Bind custom Import and Export models
        $this->app->bind(BaseImport::class, Import::class);
        $this->app->bind(BaseExport::class, Export::class);

        // Bind custom Notification model
        $this->app->bind(DatabaseNotification::class, Notification::class);

        foreach ([PurchaseOrder::class, DeliveryNote::class, Project::class, Reminder::class, CashEntry::class] as $model) {
            Gate::policy($model, RochiRecordPolicy::class);
        }

        Notifications::alignment(Alignment::Center);

        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, static fn () => view('filament.company.rochi.loading-screen'));

        FilamentAsset::register([
            Js::make('top-navigation', __DIR__ . '/../../resources/js/top-navigation.js'),
            Js::make('history-fix', __DIR__ . '/../../resources/js/history-fix.js'),
            Js::make('custom-print', __DIR__ . '/../../resources/js/custom-print.js'),
        ]);
    }
}
