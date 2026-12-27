<?php

namespace App\Support;

use App\Scopes\CurrentCompanyScope;
use Illuminate\Database\Eloquent\Builder;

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
}
