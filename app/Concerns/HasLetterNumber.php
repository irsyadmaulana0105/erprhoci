<?php

namespace App\Concerns;

use App\Support\LetterNumber;

trait HasLetterNumber
{
    abstract public static function numberPrefix(): string;

    public static function bootHasLetterNumber(): void
    {
        static::creating(static function (self $model) {
            if (blank($model->number)) {
                $model->number = static::nextNumber($model->company_id ?? session('current_company_id'));
            }
        });
    }

    public static function nextNumber(int $companyId): string
    {
        return LetterNumber::next(static::query(), 'number', static::numberPrefix(), $companyId);
    }
}
