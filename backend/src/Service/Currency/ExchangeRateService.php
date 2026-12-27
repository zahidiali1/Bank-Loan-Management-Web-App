<?php

declare(strict_types=1);

namespace App\Service\Currency;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Provides USD-based exchange rates with a 12h cache and a bundled fallback
 * snapshot so the settings currency converter still works offline.
 */
final class ExchangeRateService
{
    private const CACHE_KEY = 'app.exchange_rates.usd.v1';
    private const LIVE_TTL = 43200;
    private const FALLBACK_TTL = 300;

    public function __construct(
        #[Autowire('%env(EXCHANGE_RATE_API_URL)%')]
        private readonly string $apiUrl,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire(service: 'cache.app')]
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return array{base:string,rates:array<string,float>,fetchedAt:string,source:string}
     */
    public function getRates(): array
    {
        return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $live = $this->fetchLive();
            if ($live !== null) {
                $item->expiresAfter(self::LIVE_TTL);

                return $live;
            }

            $item->expiresAfter(self::FALLBACK_TTL);

            return $this->fallbackRates();
        });
    }

    /**
     * @return array{base:string,rates:array<string,float>,fetchedAt:string,source:string}|null
     */
    private function fetchLive(): ?array
    {
        $url = trim($this->apiUrl);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }

        try {
            $raw = $this->request($url);
            if ($raw === null) {
                return null;
            }
            /** @var array<string,mixed> $data */
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (($data['result'] ?? null) !== 'success' || !is_array($data['rates'] ?? null)) {
                return null;
            }
            $rates = $this->normalizeRates($data['rates']);
            if ($rates === [] || !isset($rates['USD'])) {
                return null;
            }
            $updated = isset($data['time_last_update_unix']) && is_numeric($data['time_last_update_unix'])
                ? gmdate(DATE_ATOM, (int) $data['time_last_update_unix'])
                : gmdate(DATE_ATOM);

            return [
                'base' => 'USD',
                'rates' => $rates,
                'fetchedAt' => $updated,
                'source' => 'live',
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function request(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: BankLoanDashboard/1.0'],
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            return is_string($body) && $status >= 200 && $status < 300 ? $body : null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 6,
                'header' => "Accept: application/json\r\nUser-Agent: BankLoanDashboard/1.0\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $context);

        return is_string($body) ? $body : null;
    }

    /**
     * @param array<string,mixed> $raw
     * @return array<string,float>
     */
    private function normalizeRates(array $raw): array
    {
        $rates = [];
        foreach ($raw as $code => $value) {
            if (!is_string($code) || !preg_match('/^[A-Z]{3}$/', strtoupper($code)) || !is_numeric($value)) {
                continue;
            }
            $rate = (float) $value;
            if ($rate > 0) {
                $rates[strtoupper($code)] = $rate;
            }
        }
        $rates['USD'] = 1.0;
        ksort($rates);

        return $rates;
    }

    /**
     * @return array{base:string,rates:array<string,float>,fetchedAt:string,source:string}
     */
    private function fallbackRates(): array
    {
        $path = $this->projectDir.'/config/exchange_rates_fallback.json';
        $raw = is_file($path) ? file_get_contents($path) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $rates = is_array($decoded) ? $this->normalizeRates($decoded) : ['USD' => 1.0];
        if (!isset($rates['USD'])) {
            $rates['USD'] = 1.0;
        }
        ksort($rates);

        return [
            'base' => 'USD',
            'rates' => $rates,
            'fetchedAt' => gmdate(DATE_ATOM),
            'source' => 'fallback',
        ];
    }
}
