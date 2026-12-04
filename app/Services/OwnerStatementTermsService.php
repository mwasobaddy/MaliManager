<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Property;

/**
 * Property-level owner statement terms: the management fee percentage and
 * the resulting distribution after expenses and fees.
 */
class OwnerStatementTermsService extends Service
{
    public const FEE_PERCENT_KEY = 'owner_management_fee_percent';

    public function feePercent(Property $property): string
    {
        $settings = $property->settings ?? [];
        $percent = $settings[self::FEE_PERCENT_KEY] ?? 0;

        return number_format(max(0, min(100, (float) $percent)), 2, '.', '');
    }

    public function fee(string $collected, string $percent): string
    {
        return bcdiv(bcmul($collected, $percent, 4), '100', 2);
    }

    public function distribution(string $collected, string $expenses, string $fee): string
    {
        return bcsub(bcsub($collected, $expenses, 2), $fee, 2);
    }
}
