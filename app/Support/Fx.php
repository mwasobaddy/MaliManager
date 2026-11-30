<?php

namespace App\Support;

use App\Models\FxRate;

/**
 * Foreign-currency conversion for the reconciliation summary. Rates are
 * stored per currency (rate of one unit to KES); KES and unknown
 * currencies convert 1:1 so a missing row never blocks the summary.
 */
class Fx
{
    /**
     * Convert a decimal money string to its KES equivalent, 2dp.
     */
    public static function toKes(string $amount, string $currency): string
    {
        if (strtoupper($currency) === 'KES') {
            return bcadd($amount, '0', 2);
        }

        $rate = FxRate::query()->where('currency', strtoupper($currency))->value('rate_to_kes');

        if ($rate === null) {
            return bcadd($amount, '0', 2);
        }

        return bcmul($amount, (string) $rate, 2);
    }
}
