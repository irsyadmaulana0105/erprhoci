<?php

namespace App\Utilities\Currency;

use Akaunting\Money\Currency as ISOCurrencies;
use App\Facades\Forex;
use App\Models\Setting\Currency;
use App\Services\CompanySettingsService;

class CurrencyAccessor
{
    public static function getForexSupportedCurrencies(): ?array
    {
        return Forex::getSupportedCurrencies();
    }

    public static function getSupportedCurrencies(): array
    {
        $forexSupportedCurrencies = self::getForexSupportedCurrencies();
        $allCurrencies = self::getAllCurrencies();

        if (empty($forexSupportedCurrencies)) {
            return array_keys($allCurrencies);
        }

        return array_intersect($forexSupportedCurrencies, array_keys($allCurrencies));
    }

    public static function getAllCurrencies(): array
    {
        return ISOCurrencies::getCurrencies();
    }

    public static function getAllCurrencyOptions(): array
    {
        $allCurrencies = self::getSupportedCurrencies();

        return array_combine($allCurrencies, $allCurrencies);
    }

    public static function getAvailableCurrencies(): array
    {
        $supportedCurrencies = self::getSupportedCurrencies();

        $storedCurrencies = Currency::query()
            ->pluck('code')
            ->toArray();

        $availableCurrencies = array_diff($supportedCurrencies, $storedCurrencies);

        return array_combine($availableCurrencies, $availableCurrencies);
    }

    public static function getDefaultCurrency(): ?string
    {
        $companyId = auth()->user()?->current_company_id;

        if ($companyId === null) {
            return 'USD';
        }

        return CompanySettingsService::getDefaultCurrency($companyId);
    }

    /**
     * Mata uang yang format angkanya dipakai saat mengetik uang di formulir.
     *
     * Formulir selalu memakai dua desimal. Mata uang dengan format 1.000,00 memakai formatnya sendiri, selain itu 1,000.00.
     */
    public static function getFormCurrency(): string
    {
        $code = self::getDefaultCurrency() ?? 'USD';
        $currency = currency($code);

        $usesCommaDecimal = $currency->getDecimalMark() === ',' && $currency->getThousandsSeparator() === '.' && $currency->getPrecision() === 2;

        return $usesCommaDecimal ? $code : 'USD';
    }
}
