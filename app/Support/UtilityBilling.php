<?php

namespace App\Support;

use App\Enums\UtilityChargeKind;
use App\Models\FxRate;
use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\Unit;
use App\Models\UtilityCharge;
use App\Models\UtilityReading;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns utility charges into payable figures.
 *
 * Metered lines bill consumption *since the last billed reading* at the
 * charge rate; fixed lines bill the per-unit amount; pending one-time
 * lines list at face value until Phase B invoices consume them. Everything
 * is computed — nothing is stored — so the numbers always reflect the
 * current readings and the current charge setup.
 *
 * A charge in another currency is converted to the lease currency with
 * the daily Fx rates for display. Arrears deliberately does not convert:
 * money owed must not float with the exchange rate.
 */
final class UtilityBilling
{
    /**
     * @return array{lines: list<array{charge_id: int, name: string, kind: string, detail: string, amount: string, absorbed: string, last_reading: string|null, last_read_on: string|null}>, extra_lines: list<array{extra_id: int, name: string, kind: string, detail: string, amount: string}>, metered: string, fixed: string, shared: string, absorbed: string, extras: string, total: string}
     */
    public static function breakdownForLease(Lease $lease): array
    {
        if ($lease->unit_id === null) {
            return self::empty();
        }

        $charges = UtilityCharge::query()
            ->where('property_id', $lease->property_id)
            ->where('is_active', true)
            ->whereHas('units', fn ($query) => $query->where('units.id', $lease->unit_id))
            ->with(['units' => fn ($query) => $query->where('units.id', $lease->unit_id)])
            ->get();

        $toCurrency = strtoupper((string) ($lease->currency ?? 'KES'));

        $lines = [];
        $extraLines = [];
        $metered = '0.00';
        $fixed = '0.00';
        $shared = '0.00';
        $absorbed = '0.00';
        $extras = '0.00';

        $sharedCharges = $charges->where('kind', UtilityChargeKind::Shared);
        $sharedShares = self::sharesForCharges($sharedCharges, $lease->property_id);

        foreach (self::extrasForLease($lease) as $extra) {
            $amount = self::inLease(number_format((float) $extra->amount, 2, '.', ''), $extra->currency, $toCurrency);
            $extraLines[] = [
                'extra_id' => $extra->id,
                'name' => $extra->name,
                'kind' => $extra->kind,
                'detail' => $extra->kind === 'one_time' ? 'one-time' : 'per period',
                'amount' => $amount,
            ];
            $extras = bcadd($extras, $amount, 2);
        }

        foreach ($charges as $charge) {
            $pivot = $charge->units->first()?->pivot;

            if ($pivot === null) {
                continue;
            }

            if ($charge->kind === UtilityChargeKind::Metered && $charge->utility !== null) {
                $unbilled = self::unbilledConsumption($lease->unit_id, $charge->utility->value, $pivot->last_billed_reading_id);
                $rate = rtrim(rtrim((string) ($charge->rate ?? 0), '0'), '.');
                $amount = self::inLease(bcmul($unbilled['consumption'], (string) ($charge->rate ?? 0), 2), $charge->currency, $toCurrency);
                $lines[] = [
                    'charge_id' => $charge->id,
                    'name' => $charge->name,
                    'kind' => $charge->kind->value,
                    'detail' => "{$unbilled['consumption']} {$charge->utility->unitOfMeasure()} × {$rate}",
                    'amount' => $amount,
                    'absorbed' => '0.00',
                    'last_reading' => $unbilled['last_reading'] !== null ? "{$unbilled['last_reading']} {$charge->utility->unitOfMeasure()}" : null,
                    'last_read_on' => $unbilled['last_read_on'],
                ];
                $metered = bcadd($metered, $amount, 2);

                continue;
            }

            if ($charge->kind === UtilityChargeKind::Fixed && $pivot->amount !== null) {
                $amount = self::inLease(number_format((float) $pivot->amount, 2, '.', ''), $charge->currency, $toCurrency);
                $lines[] = [
                    'charge_id' => $charge->id,
                    'name' => $charge->name,
                    'kind' => $charge->kind->value,
                    'detail' => 'per period',
                    'amount' => $amount,
                    'absorbed' => '0.00',
                    'last_reading' => null,
                    'last_read_on' => null,
                ];
                $fixed = bcadd($fixed, $amount, 2);

                continue;
            }

            if ($charge->kind === UtilityChargeKind::Shared) {
                $share = $sharedShares[$charge->id] ?? null;
                $amount = $share['units'][(int) $lease->unit_id] ?? null;

                if ($share === null || $amount === null) {
                    continue;
                }

                $amount = self::inLease($amount, $charge->currency, $toCurrency);

                $lines[] = [
                    'charge_id' => $charge->id,
                    'name' => $charge->name,
                    'kind' => $charge->kind->value,
                    'detail' => $share['detail'],
                    'amount' => $amount,
                    'absorbed' => $share['absorbed'],
                    'last_reading' => null,
                    'last_read_on' => null,
                ];
                $shared = bcadd($shared, $amount, 2);
                $absorbed = bcadd($absorbed, $share['absorbed'], 2);
            }
        }

        return [
            'lines' => $lines,
            'extra_lines' => $extraLines,
            'metered' => $metered,
            'fixed' => $fixed,
            'shared' => $shared,
            'absorbed' => $absorbed,
            'extras' => $extras,
            'total' => bcadd(bcadd(bcadd((string) ($lease->rent_amount ?? 0), bcadd($metered, $fixed, 2), 2), $shared, 2), $extras, 2),
        ];
    }

    /**
     * Page-level totals for a batch of leases: one charge query and one
     * latest-readings query regardless of row count, so the table never
     * pays per-row.
     *
     * @param  Collection<int, Lease>  $leases
     * @return array<int, array{metered: string, fixed: string, shared: string, extras: string, total: string}>
     */
    public static function totalsForLeases(Collection $leases): array
    {
        $result = [];

        foreach ($leases->groupBy('property_id') as $leasesInProperty) {
            $propertyId = (int) $leasesInProperty->first()->property_id;

            $charges = UtilityCharge::query()
                ->where('property_id', $propertyId)
                ->where('is_active', true)
                ->with(['units' => fn ($query) => $query->whereIn(
                    'units.id',
                    $leasesInProperty->map(fn (Lease $lease) => $lease->unit_id)->filter()->all()
                )])
                ->get();

            $byUnit = [];
            foreach ($charges as $charge) {
                foreach ($charge->units as $unit) {
                    $byUnit[$unit->id][] = ['charge' => $charge, 'pivot' => $unit->pivot];
                }
            }

            $sharedCharges = $charges->where('kind', UtilityChargeKind::Shared);
            $sharedShares = self::sharesForCharges($sharedCharges, $propertyId);

            $extrasByLease = self::extrasTotals($leasesInProperty);

            $readings = self::latestReadings(
                $leasesInProperty->map(fn (Lease $lease) => $lease->unit_id)->filter()->all(),
                $charges->where('kind', UtilityChargeKind::Metered)->map(fn ($charge) => $charge->utility->value)->filter()->unique()->all()
            );

            foreach ($leasesInProperty as $lease) {
                $toCurrency = strtoupper((string) ($lease->currency ?? 'KES'));
                $metered = '0.00';
                $fixed = '0.00';
                $shared = '0.00';
                $extras = $extrasByLease[$lease->id] ?? '0.00';

                foreach ($byUnit[$lease->unit_id] ?? [] as ['charge' => $charge, 'pivot' => $pivot]) {
                    if ($charge->kind === UtilityChargeKind::Metered && $charge->utility !== null) {
                        $unbilled = self::unbilledFromReading(
                            $readings[$lease->unit_id.'|'.$charge->utility->value] ?? null,
                            $pivot->last_billed_reading_id,
                            $charge->utility->value
                        );
                        $metered = bcadd($metered, self::inLease(bcmul($unbilled['consumption'], (string) ($charge->rate ?? 0), 2), $charge->currency, $toCurrency), 2);
                    } elseif ($charge->kind === UtilityChargeKind::Fixed && $pivot->amount !== null) {
                        $fixed = bcadd($fixed, self::inLease(number_format((float) $pivot->amount, 2, '.', ''), $charge->currency, $toCurrency), 2);
                    } elseif ($charge->kind === UtilityChargeKind::Shared) {
                        $share = $sharedShares[$charge->id] ?? null;
                        $amount = $share['units'][(int) $lease->unit_id] ?? '0.00';
                        $shared = bcadd($shared, self::inLease($amount, $charge->currency, $toCurrency), 2);
                    }
                }

                $result[$lease->id] = [
                    'metered' => $metered,
                    'fixed' => $fixed,
                    'shared' => $shared,
                    'extras' => $extras,
                    'total' => bcadd(bcadd(bcadd((string) ($lease->rent_amount ?? 0), bcadd($metered, $fixed, 2), 2), $shared, 2), $extras, 2),
                ];
            }
        }

        return $result;
    }

    /**
     * Per-charge shares for a batch of shared (RUBS) charges: one pivot
     * query and one active-lease count regardless of charge count.
     *
     * Vacancy rule `share` (default) spreads the whole master across
     * occupied units. `absorb` bills every assigned unit its equal slice
     * and leaves the vacant slices to the landlord as a visible absorbed
     * cost instead of silently inflating other tenants' bills.
     *
     * @param  Collection<int, UtilityCharge>  $sharedCharges
     * @return array<int, array{units: array<int, string>, absorbed: string, detail: string}>
     */
    private static function sharesForCharges(Collection $sharedCharges, int $propertyId): array
    {
        if ($sharedCharges->isEmpty()) {
            return [];
        }

        $chargeIds = $sharedCharges->map(fn (UtilityCharge $charge) => $charge->id)->all();

        $unitIdsByCharge = [];
        foreach (DB::table('utility_charge_unit')->whereIn('utility_charge_id', $chargeIds)->get(['utility_charge_id', 'unit_id']) as $row) {
            $unitIdsByCharge[(int) $row->utility_charge_id][] = (int) $row->unit_id;
        }

        $allUnitIds = array_values(array_unique(array_merge(...array_values($unitIdsByCharge ?: [[]]))));

        $counts = $allUnitIds === []
            ? []
            : Lease::query()->active()
                ->where('property_id', $propertyId)
                ->whereIn('unit_id', $allUnitIds)
                ->groupBy('unit_id')
                ->selectRaw('unit_id, COUNT(*) as c')
                ->pluck('c', 'unit_id')
                ->map(fn ($c) => (int) $c)
                ->all();

        $result = [];
        foreach ($sharedCharges as $charge) {
            $unitIds = $unitIdsByCharge[$charge->id] ?? [];

            if ($unitIds === []) {
                continue;
            }

            if (($charge->vacancy_rule ?? 'share') === 'absorb') {
                $result[$charge->id] = self::absorbedShares($charge, $unitIds, $counts);

                continue;
            }

            $weights = [];
            foreach ($unitIds as $unitId) {
                $weights[$unitId] = $charge->allocation === 'occupants'
                    ? (int) ($counts[$unitId] ?? 0)
                    : 1;
            }

            $basis = 'units';
            if ($charge->allocation === 'occupants' && array_sum($weights) > 0) {
                $basis = 'occupants';
            } elseif ($charge->allocation === 'occupants') {
                // All vacant: split equally so the master bill still ties.
                $weights = array_fill_keys($unitIds, 1);
            }

            $divisor = $basis === 'occupants' ? array_sum($weights) : count($unitIds);
            $master = number_format((float) ($charge->master_amount ?? 0), 2, '.', '');

            $result[$charge->id] = [
                'units' => self::sharedShares($master, $weights),
                'absorbed' => '0.00',
                'detail' => "shared master {$master} {$charge->currency} ÷ {$divisor} {$basis}",
            ];
        }

        return $result;
    }

    /**
     * Absorb-mode shares: every assigned unit owns an equal slice, occupied
     * units are billed, and the vacant slices sum to the landlord's
     * absorbed cost. Largest-remainder keeps the slices tied to the cent.
     *
     * @param  list<int>  $unitIds
     * @param  array<int, int>  $counts  active leases per unit
     * @return array{units: array<int, string>, absorbed: string, detail: string}
     */
    private static function absorbedShares(UtilityCharge $charge, array $unitIds, array $counts): array
    {
        $master = number_format((float) ($charge->master_amount ?? 0), 2, '.', '');
        $slices = self::sharedShares($master, array_fill_keys($unitIds, 1));

        $absorbed = '0.00';
        foreach ($unitIds as $unitId) {
            if (($counts[$unitId] ?? 0) === 0) {
                $absorbed = bcadd($absorbed, $slices[$unitId], 2);
            }
        }

        $vacant = count(array_filter($unitIds, fn (int $unitId): bool => ($counts[$unitId] ?? 0) === 0));

        return [
            'units' => $slices,
            'absorbed' => $absorbed,
            'detail' => "shared master {$master} {$charge->currency} ÷ ".count($unitIds)." units, {$absorbed} absorbed ({$vacant} vacant)",
        ];
    }

    /**
     * Splits a master bill across weighted units with largest-remainder,
     * so the lines tie to the master total to the cent instead of leaking
     * a cent to rounding on every period.
     *
     * @param  array<int, int>  $weights  unit id => weight
     * @return array<int, string> unit id => amount
     */
    public static function sharedShares(string $masterAmount, array $weights): array
    {
        $total = array_sum($weights);

        if ($total <= 0 || bccomp($masterAmount, '0', 2) <= 0) {
            return array_map(fn () => '0.00', $weights);
        }

        $totalCents = (int) round((float) $masterAmount * 100);
        $floors = [];
        $fractions = [];
        foreach ($weights as $unitId => $weight) {
            $exact = $totalCents * $weight / $total;
            $floors[$unitId] = (int) floor($exact);
            $fractions[$unitId] = $exact - $floors[$unitId];
        }

        $remainder = $totalCents - array_sum($floors);
        arsort($fractions);
        foreach (array_keys($fractions) as $unitId) {
            if ($remainder <= 0) {
                break;
            }
            $floors[$unitId]++;
            $remainder--;
        }

        return array_map(fn (int $cents) => number_format($cents / 100, 2, '.', ''), $floors);
    }

    /**
     * Days in a billing period for a frequency, from a reference date
     * inside it. Daily is one day, weekly seven, yearly the year's length;
     * monthly (and anything unknown) the calendar month's length.
     */
    public static function periodDays(string $frequency, ?CarbonImmutable $reference = null): int
    {
        $ref = $reference ?? now()->toImmutable();

        return match ($frequency) {
            'daily' => 1,
            'weekly' => 7,
            'yearly' => $ref->isLeapYear() ? 366 : 365,
            default => $ref->daysInMonth,
        };
    }

    /**
     * Pro-rates a fixed full-period amount by days occupied. Period length
     * comes from the frequency; occupancy is the overlap of the occupied
     * window with the period, clamped to the period. A full-period stay
     * returns the face amount with a `per period` label.
     *
     * Display math only for now: Phase B invoices will call this per line.
     *
     * @return array{amount: string, days_occupied: int, days_in_period: int, full: bool, label: string}
     */
    public static function prorate(string $amount, string $frequency, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, CarbonImmutable $occupiedFrom, ?CarbonImmutable $occupiedTo = null): array
    {
        $period = self::periodDays($frequency, $periodStart);
        $occupiedTo ??= $periodEnd;

        $from = $occupiedFrom->greaterThan($periodStart) ? $occupiedFrom : $periodStart;
        $to = $occupiedTo->lessThan($periodEnd) ? $occupiedTo : $periodEnd;

        // Inclusive day counts: a same-day move-in/move-out still bills a day.
        $occupied = $to->lessThan($from) ? 0 : (int) ($from->diffInDays($to) + 1);
        $occupied = min(max($occupied, 0), $period);

        if ($occupied >= $period) {
            return [
                'amount' => number_format((float) $amount, 2, '.', ''),
                'days_occupied' => $occupied,
                'days_in_period' => $period,
                'full' => true,
                'label' => 'per period',
            ];
        }

        $prorated = number_format(round((float) $amount * $occupied / $period, 2), 2, '.', '');

        return [
            'amount' => $prorated,
            'days_occupied' => $occupied,
            'days_in_period' => $period,
            'full' => false,
            'label' => "prorated {$occupied} of {$period} days",
        ];
    }

    /**
     * Unbilled consumption for one unit+utility: latest reading minus the
     * last billed reading. A null marker means nothing was ever billed, so
     * everything on record counts — new charges backfill the marker at
     * setup instead, so this path only sees legacy gaps.
     *
     * @return array{consumption: string, last_reading: string|null, last_read_on: string|null}
     */
    private static function unbilledConsumption(int $unitId, string $utility, mixed $lastBilledReadingId): array
    {
        $latest = UtilityReading::query()
            ->where('unit_id', $unitId)
            ->where('utility', $utility)
            ->orderByDesc('id')
            ->first();

        return self::unbilledFromReading($latest, $lastBilledReadingId, $utility);
    }

    /**
     * @return array{consumption: string, last_reading: string|null, last_read_on: string|null}
     */
    private static function unbilledFromReading(?UtilityReading $latest, mixed $lastBilledReadingId, string $utility): array
    {
        if ($latest === null) {
            return ['consumption' => '0.00', 'last_reading' => null, 'last_read_on' => null];
        }

        $billed = null;
        if ($lastBilledReadingId !== null) {
            $billed = UtilityReading::query()->whereKey($lastBilledReadingId)->first();
        }

        $consumption = $billed === null
            ? (string) ($latest->consumption ?? $latest->reading ?? 0)
            : bcsub((string) $latest->reading, (string) $billed->reading, 3);

        if (bccomp($consumption, '0', 3) < 0) {
            $consumption = '0.00';
        }

        return [
            'consumption' => number_format((float) $consumption, 3, '.', ''),
            'last_reading' => (string) $latest->reading,
            'last_read_on' => $latest->read_on?->toDateString(),
        ];
    }

    /**
     * Latest reading per unit+utility pair in one query, keyed
     * `"{unit_id}|{utility}"`. Bounded by pair count, never by history.
     *
     * @param  list<int>  $unitIds
     * @param  list<string>  $utilities
     * @return array<string, UtilityReading>
     */
    private static function latestReadings(array $unitIds, array $utilities): array
    {
        if ($unitIds === [] || $utilities === []) {
            return [];
        }

        $ids = UtilityReading::query()
            ->whereIn('unit_id', array_values(array_unique($unitIds)))
            ->whereIn('utility', array_values(array_unique($utilities)))
            ->groupBy('unit_id', 'utility')
            ->selectRaw('MAX(id) as id')
            ->pluck('id');

        return UtilityReading::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy(fn (UtilityReading $reading) => $reading->unit_id.'|'.$reading->utility->value)
            ->all();
    }

    /**
     * Active extras billable on one lease, in the lease currency.
     * One-time extras drop out once consumed (Phase B stamps that); fixed
     * extras bill every period. Inactive or foreign-currency extras wait.
     *
     * @return Collection<int, LeaseAdditionalCharge>
     */
    private static function extrasForLease(Lease $lease): Collection
    {
        if ($lease->id === null) {
            return collect();
        }

        return LeaseAdditionalCharge::query()
            ->where('lease_id', $lease->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (LeaseAdditionalCharge $extra): bool => $extra->kind !== 'one_time' || $extra->consumed_at === null)
            ->values();
    }

    /**
     * Billable extras per lease for a batch already grouped to one property:
     * one query regardless of row count. Foreign-currency extras convert to
     * each lease's currency with the daily Fx rates.
     *
     * @param  Collection<int, Lease>  $leases
     * @return array<int, string> lease id => subtotal
     */
    private static function extrasTotals(Collection $leases): array
    {
        $byLease = [];
        $currencies = [];
        $ids = [];
        foreach ($leases as $lease) {
            $ids[] = $lease->id;
            $currencies[$lease->id] = strtoupper((string) ($lease->currency ?? 'KES'));
        }

        $extras = LeaseAdditionalCharge::query()
            ->whereIn('lease_id', $ids)
            ->where('is_active', true)
            ->get();

        foreach ($extras as $extra) {
            if ($extra->kind === 'one_time' && $extra->consumed_at !== null) {
                continue;
            }
            $byLease[$extra->lease_id] = bcadd(
                $byLease[$extra->lease_id] ?? '0.00',
                self::inLease(number_format((float) $extra->amount, 2, '.', ''), $extra->currency, $currencies[$extra->lease_id] ?? 'KES'),
                2
            );
        }

        return $byLease;
    }

    /**
     * Same-currency passthrough, cross-currency conversion through KES.
     * Unknown currencies convert 1:1 so a missing rate never blanks a bill.
     */
    private static function inLease(string $amount, ?string $from, string $to): string
    {
        if ($from === null || strtoupper($from) === strtoupper($to)) {
            return $amount;
        }

        return self::convertThroughKes($amount, $from, $to);
    }

    /**
     * Foreign-to-foreign conversion through KES: amount → KES at the stored
     * rate, then KES → target by dividing. No target rate row means 1:1.
     */
    private static function convertThroughKes(string $amount, string $from, string $to): string
    {
        $kes = Fx::toKes($amount, $from);

        if (strtoupper($to) === 'KES') {
            return $kes;
        }

        $rate = FxRate::query()->where('currency', strtoupper($to))->value('rate_to_kes');

        if ($rate === null || bccomp((string) $rate, '0', 6) === 0) {
            return $amount;
        }

        return number_format((float) bcdiv($kes, (string) $rate, 6), 2, '.', '');
    }

    /**
     * Landlord-absorbed shared-bill cost for one property this period: the
     * vacant slices of absorb-rule charges. Display only — absorbed money
     * is never billed to any lease.
     */
    public static function absorbedForProperty(int $propertyId): string
    {
        $charges = UtilityCharge::query()
            ->where('property_id', $propertyId)
            ->where('is_active', true)
            ->where('kind', UtilityChargeKind::Shared)
            ->get();

        $absorbed = '0.00';
        foreach (self::sharesForCharges($charges, $propertyId) as $share) {
            $absorbed = bcadd($absorbed, $share['absorbed'], 2);
        }

        return $absorbed;
    }

    /**
     * @return array{lines: list<array{charge_id: int, name: string, kind: string, detail: string, amount: string, last_reading: string|null, last_read_on: string|null}>, extra_lines: list<array{extra_id: int, name: string, kind: string, detail: string, amount: string}>, metered: string, fixed: string, shared: string, extras: string, total: string}
     */
    private static function empty(): array
    {
        return ['lines' => [], 'extra_lines' => [], 'metered' => '0.00', 'fixed' => '0.00', 'shared' => '0.00', 'absorbed' => '0.00', 'extras' => '0.00', 'total' => '0.00'];
    }
}
