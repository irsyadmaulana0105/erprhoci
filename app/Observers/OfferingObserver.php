<?php

namespace App\Observers;

use App\Models\Accounting\DocumentLineItem;
use App\Models\Common\Offering;

class OfferingObserver
{
    /**
     * Handle the Offering "created" event.
     */
    public function created(Offering $offering): void
    {
        //
    }

    public function saving(Offering $offering): void
    {
        $offering->clearSellableAdjustments();
        $offering->clearPurchasableAdjustments();

        if (! config('portal.show_accounting_menu')) {
            $offering->fillUncategorizedAccounts();
        }
    }

    /**
     * Baris surat lama mengambil namanya dari katalog, jadi namanya disalin dulu sebelum barangnya hilang.
     */
    public function deleting(Offering $offering): void
    {
        DocumentLineItem::query()
            ->whereBelongsTo($offering)
            ->whereNull('name')
            ->eachById(static function (DocumentLineItem $line): void {
                ['name' => $name, 'detail' => $detail] = $line->letterText();
                $line->updateQuietly(['name' => $name, 'description' => $detail]);
            });
    }

    /**
     * Handle the Offering "updated" event.
     */
    public function updated(Offering $offering): void
    {
        //
    }

    /**
     * Handle the Offering "deleted" event.
     */
    public function deleted(Offering $offering): void
    {
        //
    }

    /**
     * Handle the Offering "restored" event.
     */
    public function restored(Offering $offering): void
    {
        //
    }

    /**
     * Handle the Offering "force deleted" event.
     */
    public function forceDeleted(Offering $offering): void
    {
        //
    }
}
