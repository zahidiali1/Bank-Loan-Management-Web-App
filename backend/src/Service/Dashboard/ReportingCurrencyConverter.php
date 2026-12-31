<?php

declare(strict_types=1);

namespace App\Service\Dashboard;

use App\Service\Currency\ExchangeRateService;

/**
 * Normalizes portfolio amounts into the dashboard reporting currency (MAD).
 */
final class ReportingCurrencyConverter
{
    public const REPORTING_CURRENCY = 'MAD';

    public function __construct(
        private readonly ExchangeRateService $exchangeRates,
    ) {
    }

    /**
     * @return array<string, float>
     */
    public function rates(): array
    {
        return $this->exchangeRates->getRates()['rates'];
    }

    /**
     * @param array<string, float> $rates
     */
    public function toReporting(string $amount, string $currency, array $rates): string
    {
        $normalized = $this->normalize($amount);
        $from = strtoupper(trim($currency));
        if ($from === '' || $from === self::REPORTING_CURRENCY) {
            return $normalized;
        }

        $fromRate = $rates[$from] ?? null;
        $toRate = $rates[self::REPORTING_CURRENCY] ?? null;
        if ($fromRate === null || $toRate === null || $fromRate <= 0 || $toRate <= 0) {
            return $normalized;
        }

        // Rates are units per USD, so amount * (toRate / fromRate) converts between currencies.
        $factor = bcdiv(number_format($toRate, 8, '.', ''), number_format($fromRate, 8, '.', ''), 12);
        $converted = bcmul($normalized, $factor, 6);

        // Round half-up to 2 decimals without leaving bcmath.
        return bcadd(bcadd($converted, '0.005', 3), '0', 2);
    }

    public function normalize(string $amount): string
    {
        return bcadd($amount === '' ? '0' : $amount, '0', 2);
    }
}
