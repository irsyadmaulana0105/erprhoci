<?php

namespace App\Support;

use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Models\Accounting\Estimate;
use App\Models\Rochi\PurchaseOrder;
use App\Scopes\CurrentCompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LetterNumber
{
    private const MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * Nomor surat RHOCI, misalnya 001/PO/RHOCI/XII/2026. Urutannya mulai lagi dari 001 setiap tahun.
     */
    public static function next(Builder $query, string $column, string $type, int $companyId): string
    {
        $today = company_today();
        $code = config('portal.letter_code');

        $last = $query
            ->withoutGlobalScope(CurrentCompanyScope::class)
            ->where('company_id', $companyId)
            ->where($column, 'like', "%/{$type}/{$code}/%/{$today->year}")
            ->pluck($column)
            ->map(static fn (string $number) => (int) $number)
            ->max() ?? 0;

        return implode('/', [str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT), $type, $code, self::MONTHS[$today->month - 1], $today->year]);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function suggest(string $model): string
    {
        return $model === Estimate::class
            ? Estimate::getNextDocumentNumber()
            : $model::nextNumber(auth()->user()->current_company_id);
    }

    public static function isLocked(Model $record): bool
    {
        return $record instanceof Estimate ? $record->hasBeenSent() : ! $record->isEditable();
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<array{number: ?string, party: ?string, isLocked: bool, url: string}>
     */
    public static function recent(string $model): array
    {
        [$column, $party, $resource] = match ($model) {
            Estimate::class => ['estimate_number', 'client', EstimateResource::class],
            PurchaseOrder::class => ['number', 'vendor', PurchaseOrderResource::class],
            default => ['number', 'client', DeliveryNoteResource::class],
        };

        return $model::query()->with($party)->latest('id')->limit(20)->get()
            ->map(static fn (Model $record) => [
                'number' => $record->getAttribute($column),
                'party' => $record->getRelation($party)?->name,
                'isLocked' => self::isLocked($record),
                'url' => $resource::getUrl(self::isLocked($record) ? 'view' : 'edit', ['record' => $record]),
            ])
            ->all();
    }
}
