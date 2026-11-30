<?php

namespace App\Actions\Fx;

use App\Models\FxRate;
use App\Models\Payment;
use App\Services\Service;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Refreshes foreign-currency conversion rates from the keyless daily API
 * configured in services.fx. Rates arrive quoted against KES
 * ({rates:{USD: 0.0077}} = 1 KES buys 0.0077 USD), so the stored
 * rate_to_kes is the reciprocal. Only currencies the ledger actually
 * holds (plus a small seed list) are stored — the table is a working
 * set, and Fx::toKes falls back to 1:1 for anything unlisted.
 *
 * Never blanks the table: a timeout, a 5xx, or a malformed payload logs
 * a warning and keeps yesterday's rates. Stale rates beat no rates.
 *
 * @return array{updated: int, base: string}
 */
class RefreshFxRates extends Service
{
    /**
     * @return array{updated: int, base: string}
     */
    public function handle(): array
    {
        $url = (string) config('services.fx.url');
        $timeout = (int) config('services.fx.timeout', 15);

        try {
            $response = Http::timeout($timeout)->get($url);
        } catch (\Throwable $exception) {
            Log::warning('FX refresh unreachable, keeping existing rates.', [
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);

            return ['updated' => 0, 'base' => 'KES'];
        }

        if (! $response->successful()) {
            Log::warning('FX refresh failed, keeping existing rates.', [
                'url' => $url,
                'status' => $response->status(),
            ]);

            return ['updated' => 0, 'base' => 'KES'];
        }

        $rates = $response->json('rates');

        if (! is_array($rates) || $rates === []) {
            Log::warning('FX refresh malformed, keeping existing rates.', ['url' => $url]);

            return ['updated' => 0, 'base' => 'KES'];
        }

        $wanted = $this->wantedCurrencies($rates);
        $updated = 0;

        $this->transaction(function () use ($wanted, $rates, &$updated): void {
            foreach ($wanted as $currency) {
                $perKes = (float) $rates[$currency];

                if ($perKes <= 0) {
                    continue;
                }

                FxRate::updateOrCreate(
                    ['currency' => $currency],
                    ['rate_to_kes' => number_format(1 / $perKes, 6, '.', '')]
                );
                $updated++;
            }
        });

        return ['updated' => $updated, 'base' => 'KES'];
    }

    /**
     * The ledger's currencies plus the majors, intersected with what the
     * provider actually quoted. Anything else keeps the 1:1 fallback.
     *
     * @return list<string>
     */
    private function wantedCurrencies(array $rates): array
    {
        $held = Payment::query()->select('currency')->distinct()->pluck('currency')->all();
        $held = array_map(fn ($currency): string => strtoupper((string) $currency), $held);

        $candidates = array_unique([...$held, 'USD', 'EUR', 'GBP', 'KES']);

        return array_values(array_filter(
            $candidates,
            fn (string $currency): bool => $currency !== 'KES' && isset($rates[$currency]) && is_numeric($rates[$currency])
        ));
    }
}
