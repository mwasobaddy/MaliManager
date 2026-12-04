<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OwnerPayout;
use App\Models\OwnerStatementSnapshot;
use App\Models\Property;
use Carbon\CarbonImmutable;

/**
 * Property-level owner statement terms: a history of management fee rules,
 * VAT/minimums, a reserve with target and release, and the opening balance
 * carried from the previous closed distribution.
 */
class OwnerStatementTermsService extends Service
{
    public const RULES_KEY = 'owner_fee_rules';

    public const FEE_PERCENT_KEY = 'owner_management_fee_percent';

    public const FEE_FIXED_KEY = 'owner_management_fee_fixed';

    public const FEE_VAT_KEY = 'owner_management_fee_vat_percent';

    public const FEE_MINIMUM_KEY = 'owner_management_fee_minimum';

    public const FEE_FROM_KEY = 'owner_management_fee_from';

    public const FEE_UNTIL_KEY = 'owner_management_fee_until';

    public const RESERVE_KEY = 'owner_reserve';

    public const RESERVE_TERMS_KEY = 'owner_reserve_terms';

    public const RESERVE_TARGET_KEY = 'owner_reserve_target';

    public const RESERVE_RELEASE_KEY = 'owner_reserve_release';

    public const OPENING_BALANCE_KEY = 'owner_opening_balance';

    public function feePercent(Property $property): string
    {
        $rules = $this->rules($property);

        return $rules === [] ? '0.00' : (string) end($rules)['percent'];
    }

    /**
     * @return list<array{from: string|null, until: string|null, currency: string|null, percent: string, fixed: string, vat_percent: string, minimum: string}>
     */
    public function rules(Property $property): array
    {
        $settings = $property->settings ?? [];
        $stored = $settings[self::RULES_KEY] ?? null;

        if (is_array($stored) && $stored !== []) {
            $rules = array_map(fn (array $rule): array => [
                'from' => filled($rule['from'] ?? null) ? (string) $rule['from'] : null,
                'until' => filled($rule['until'] ?? null) ? (string) $rule['until'] : null,
                'currency' => filled($rule['currency'] ?? null) ? strtoupper((string) $rule['currency']) : null,
                'percent' => number_format(max(0, (float) ($rule['percent'] ?? 0)), 2, '.', ''),
                'fixed' => number_format(max(0, (float) ($rule['fixed'] ?? 0)), 2, '.', ''),
                'vat_percent' => number_format(max(0, min(100, (float) ($rule['vat_percent'] ?? 0))), 2, '.', ''),
                'minimum' => number_format(max(0, (float) ($rule['minimum'] ?? 0)), 2, '.', ''),
            ], $stored);

            usort($rules, fn (array $a, array $b): int => strcmp((string) $a['from'], (string) $b['from']));

            return array_values($rules);
        }

        $legacy = [
            'from' => filled($settings[self::FEE_FROM_KEY] ?? null) ? (string) $settings[self::FEE_FROM_KEY] : null,
            'until' => filled($settings[self::FEE_UNTIL_KEY] ?? null) ? (string) $settings[self::FEE_UNTIL_KEY] : null,
            'currency' => null,
            'percent' => $this->decimal($property, self::FEE_PERCENT_KEY),
            'fixed' => $this->decimal($property, self::FEE_FIXED_KEY),
            'vat_percent' => $this->decimal($property, self::FEE_VAT_KEY),
            'minimum' => $this->decimal($property, self::FEE_MINIMUM_KEY),
        ];

        return ($legacy['percent'] === '0.00' && $legacy['fixed'] === '0.00' && $legacy['minimum'] === '0.00')
            ? []
            : [$legacy];
    }

    /**
     * @return array{base: string, vat: string, total: string, applicable: bool}
     */
    public function fees(Property $property, string $collected, int $year, int $month, string $currency = 'KES'): array
    {
        $rule = $this->applicableRule($property, $year, $month, $currency);

        if ($rule === null) {
            return ['base' => '0.00', 'vat' => '0.00', 'total' => '0.00', 'applicable' => false];
        }

        $percentAmount = $this->fee($collected, $rule['percent']);
        $base = bccomp($percentAmount, $rule['fixed'], 2) === 1 ? $percentAmount : $rule['fixed'];

        if (bccomp($base, $rule['minimum'], 2) === -1) {
            $base = $rule['minimum'];
        }

        $vat = $this->fee($base, $rule['vat_percent']);

        return [
            'base' => $base,
            'vat' => $vat,
            'total' => bcadd($base, $vat, 2),
            'applicable' => true,
        ];
    }

    /**
     * @return array{hold: string, release: string, balance: string, target: string}
     */
    public function reserveFor(Property $property, int $year, int $month, string $currency): array
    {
        $previous = CarbonImmutable::create($year, max(1, min(12, $month)), 1)
            ->startOfMonth()
            ->subMonthNoOverflow();

        $snapshot = OwnerStatementSnapshot::query()
            ->where('property_id', $property->id)
            ->where('year', $previous->year)
            ->where('month', $previous->month)
            ->first();

        $previousBalance = '0.00';

        if ($snapshot !== null) {
            foreach ($snapshot->payload['sections'] ?? [] as $section) {
                if (strtoupper((string) ($section['currency'] ?? '')) === strtoupper($currency)) {
                    $previousBalance = number_format((float) ($section['reserve_balance'] ?? 0), 2, '.', '');
                    break;
                }
            }
        }

        $settings = $property->settings ?? [];
        $reserveTerms = $settings[self::RESERVE_TERMS_KEY][strtoupper($currency)] ?? [];
        $monthly = number_format(max(0, (float) ($reserveTerms['reserve'] ?? $this->decimal($property, self::RESERVE_KEY))), 2, '.', '');
        $target = number_format(max(0, (float) ($reserveTerms['target'] ?? $this->decimal($property, self::RESERVE_TARGET_KEY))), 2, '.', '');
        $manualRelease = number_format(max(0, (float) ($reserveTerms['release'] ?? $this->decimal($property, self::RESERVE_RELEASE_KEY))), 2, '.', '');
        $autoRelease = '0.00';

        if (bccomp($target, '0', 2) === 1) {
            if (bccomp($previousBalance, $target, 2) === 1) {
                $autoRelease = bcsub($previousBalance, $target, 2);
                $hold = '0.00';
            } else {
                $room = bcsub($target, $previousBalance, 2);
                $hold = bccomp($monthly, $room, 2) === 1 ? $room : $monthly;
            }
        } else {
            $hold = $monthly;
        }

        $release = bcadd($manualRelease, $autoRelease, 2);
        $balance = bcsub(bcadd($previousBalance, $hold, 2), $release, 2);

        return [
            'hold' => $hold,
            'release' => $release,
            'balance' => bccomp($balance, '0', 2) === -1 ? '0.00' : $balance,
            'target' => $target,
        ];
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
            $distribution = '0.00';

            foreach ($snapshot->payload['sections'] ?? [] as $section) {
                if (strtoupper((string) ($section['currency'] ?? '')) === strtoupper($currency)) {
                    $distribution = number_format((float) ($section['distribution'] ?? 0), 2, '.', '');
                    break;
                }
            }

            $paid = OwnerPayout::query()
                ->where('property_id', $property->id)
                ->where('year', $previous->year)
                ->where('month', $previous->month)
                ->where('currency', strtoupper($currency))
                ->where('status', OwnerPayout::STATUS_PAID)
                ->sum('amount');

            return bcsub($distribution, number_format((float) $paid, 2, '.', ''), 2);
        }

        return $this->decimal($property, self::OPENING_BALANCE_KEY, allowNegative: true);
    }

    public function distribution(string $collected, string $expenses, string $fee, string $reserve, string $release, string $opening): string
    {
        $net = bcsub(bcsub(bcsub($collected, $expenses, 2), $fee, 2), $reserve, 2);
        $net = bcadd($net, $release, 2);

        return bcadd($net, $opening, 2);
    }

    /**
     * @return array{rules: list<array<string, string|null>>, reserve: string, reserve_target: string, reserve_release: string, reserve_terms: array<string, array{reserve: string, target: string, release: string}>, opening_balance: string}
     */
    public function settingsFor(Property $property): array
    {
        return [
            'rules' => $this->rules($property),
            'reserve' => $this->decimal($property, self::RESERVE_KEY),
            'reserve_target' => $this->decimal($property, self::RESERVE_TARGET_KEY),
            'reserve_release' => $this->decimal($property, self::RESERVE_RELEASE_KEY),
            'reserve_terms' => is_array($property->settings[self::RESERVE_TERMS_KEY] ?? null)
                ? $property->settings[self::RESERVE_TERMS_KEY]
                : [],
            'opening_balance' => $this->decimal($property, self::OPENING_BALANCE_KEY, allowNegative: true),
        ];
    }

    public function fee(string $collected, string $percent): string
    {
        return bcdiv(bcmul($collected, $percent, 4), '100', 2);
    }

    /**
     * @return array{from: string|null, until: string|null, currency: string|null, percent: string, fixed: string, vat_percent: string, minimum: string}|null
     */
    private function applicableRule(Property $property, int $year, int $month, string $currency): ?array
    {
        $monthStart = CarbonImmutable::create($year, max(1, min(12, $month)), 1)->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();
        $applicable = null;

        foreach ($this->rules($property) as $rule) {
            if ($rule['currency'] !== null && $rule['currency'] !== strtoupper($currency)) {
                continue;
            }

            if ($rule['from'] !== null
                && CarbonImmutable::parse($rule['from'])->startOfDay()->greaterThan($monthEnd)) {
                continue;
            }

            if ($rule['until'] !== null
                && CarbonImmutable::parse($rule['until'])->endOfDay()->lessThan($monthStart)) {
                continue;
            }

            $applicable = $rule;
        }

        return $applicable;
    }

    private function decimal(Property $property, string $key, bool $allowNegative = false): string
    {
        $settings = $property->settings ?? [];
        $value = (float) ($settings[$key] ?? 0);

        return number_format($allowNegative ? $value : max(0, $value), 2, '.', '');
    }
}
