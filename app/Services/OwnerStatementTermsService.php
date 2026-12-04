<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OwnerStatementSnapshot;
use App\Models\Property;
use Carbon\CarbonImmutable;

/**
 * Property-level owner statement terms: management fee rules, VAT,
 * minimums, effective date, reserve and opening balance carry-forward.
 *
 * One rule per property; a later change does not rewrite a month that has
 * already been closed because the statement snapshot freezes its figures.
 */
class OwnerStatementTermsService extends Service
{
    public const FEE_PERCENT_KEY = 'owner_management_fee_percent';

    public const FEE_FIXED_KEY = 'owner_management_fee_fixed';

    public const FEE_VAT_KEY = 'owner_management_fee_vat_percent';

    public const FEE_MINIMUM_KEY = 'owner_management_fee_minimum';

    public const FEE_FROM_KEY = 'owner_management_fee_from';

    public const FEE_UNTIL_KEY = 'owner_management_fee_until';

    public const RESERVE_KEY = 'owner_reserve';

    public const OPENING_BALANCE_KEY = 'owner_opening_balance';

    public function feePercent(Property $property): string
    {
        return $this->decimal($property, self::FEE_PERCENT_KEY);
    }

    /**
     * @return array{base: string, vat: string, total: string, applicable: bool}
     */
    public function fees(Property $property, string $collected, int $year, int $month): array
    {
        if (! $this->applies($property, $year, $month)) {
            return ['base' => '0.00', 'vat' => '0.00', 'total' => '0.00', 'applicable' => false];
        }

        $percentAmount = $this->fee($collected, $this->decimal($property, self::FEE_PERCENT_KEY));
        $fixed = $this->decimal($property, self::FEE_FIXED_KEY);
        $base = bccomp($percentAmount, $fixed, 2) === 1 ? $percentAmount : $fixed;
        $minimum = $this->decimal($property, self::FEE_MINIMUM_KEY);

        if (bccomp($base, $minimum, 2) === -1) {
            $base = $minimum;
        }

        $vat = $this->fee($base, $this->decimal($property, self::FEE_VAT_KEY));

        return [
            'base' => $base,
            'vat' => $vat,
            'total' => bcadd($base, $vat, 2),
            'applicable' => true,
        ];
    }

    public function reserve(Property $property): string
    {
        return $this->decimal($property, self::RESERVE_KEY);
    }

    public function openingBalance(Property $property, int $year, int $month, string $currency): string
    {
        $previous = CarbonImmutable::create($year, max(1, min(12, $month)), 1)
            ->startOfMonth()
            ->subMonthNoOverflow();

        $snapshot = OwnerStatementSnapshot::query()
            ->where('property_id', $property->id)
            ->where('year', $previous->year)
            ->where('month', $previous->month)
            ->first();

        if ($snapshot !== null) {
            foreach ($snapshot->payload['sections'] ?? [] as $section) {
                if (strtoupper((string) ($section['currency'] ?? '')) === strtoupper($currency)) {
                    return number_format((float) ($section['distribution'] ?? 0), 2, '.', '');
                }
            }

            return '0.00';
        }

        return $this->decimal($property, self::OPENING_BALANCE_KEY, allowNegative: true);
    }

    public function distribution(string $collected, string $expenses, string $fee, string $reserve, string $opening): string
    {
        $net = bcsub(bcsub(bcsub($collected, $expenses, 2), $fee, 2), $reserve, 2);

        return bcadd($net, $opening, 2);
    }

    /**
     * @return array{percent: string, fixed: string, vat_percent: string, minimum: string, from: string|null, until: string|null, reserve: string, opening_balance: string}
     */
    public function settingsFor(Property $property): array
    {
        $settings = $property->settings ?? [];

        return [
            'percent' => $this->decimal($property, self::FEE_PERCENT_KEY),
            'fixed' => $this->decimal($property, self::FEE_FIXED_KEY),
            'vat_percent' => $this->decimal($property, self::FEE_VAT_KEY),
            'minimum' => $this->decimal($property, self::FEE_MINIMUM_KEY),
            'from' => filled($settings[self::FEE_FROM_KEY] ?? null)
                ? (string) $settings[self::FEE_FROM_KEY]
                : null,
            'until' => filled($settings[self::FEE_UNTIL_KEY] ?? null)
                ? (string) $settings[self::FEE_UNTIL_KEY]
                : null,
            'reserve' => $this->decimal($property, self::RESERVE_KEY),
            'opening_balance' => $this->decimal($property, self::OPENING_BALANCE_KEY, allowNegative: true),
        ];
    }

    public function fee(string $collected, string $percent): string
    {
        return bcdiv(bcmul($collected, $percent, 4), '100', 2);
    }

    private function applies(Property $property, int $year, int $month): bool
    {
        $settings = $this->settingsFor($property);
        $monthStart = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();

        if ($settings['from'] !== null
            && CarbonImmutable::parse($settings['from'])->startOfDay()->greaterThan($monthEnd)) {
            return false;
        }

        if ($settings['until'] !== null
            && CarbonImmutable::parse($settings['until'])->endOfDay()->lessThan($monthStart)) {
            return false;
        }

        return true;
    }

    private function decimal(Property $property, string $key, bool $allowNegative = false): string
    {
        $settings = $property->settings ?? [];
        $value = (float) ($settings[$key] ?? 0);

        return number_format($allowNegative ? $value : max(0, $value), 2, '.', '');
    }
}
