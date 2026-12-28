<?php

namespace App\Services\Rochi;

use App\Models\Company;
use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;

class PortalNotifier
{
    public static function send(User $user, Company $company, string $title, string $body, string $url): void
    {
        $user->notifications()->create([
            'id' => (string) str()->uuid(),
            'type' => DatabaseNotification::class,
            'company_id' => $company->id,
            'data' => Notification::make()->title($title)->body($body)->actions([Action::make('open')->label('Buka')->url($url)->markAsRead()])->getDatabaseMessage(),
        ]);

        PortalMail::sendLater($company, $user->email, $title, implode("\n\n", array_filter([$body, "Buka: {$url}", PortalMail::addressNote()])));
    }
}
