<?php

namespace App\Concerns;

use App\Scopes\CurrentCompanyScope;

trait HasYearlyNumber
{
    abstract public static function numberPrefix(): string;

    public static function bootHasYearlyNumber(): void
    {
        static::creating(static function (self $model) {
            if (blank($model->number)) {
                $model->number = static::nextNumber($model->company_id ?? session('current_company_id'));
            }
        });
    }

    public static function nextNumber(int $companyId): string
    {
        $prefix = static::numberPrefix() . '-' . company_today()->year . '-';

        $last = static::query()
            ->withoutGlobalScope(CurrentCompanyScope::class)
            ->where('company_id', $companyId)
            ->where('number', 'like', "{$prefix}%")
            ->pluck('number')
            ->map(static fn (string $number) => (int) substr($number, strlen($prefix)))
            ->max() ?? 0;

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
