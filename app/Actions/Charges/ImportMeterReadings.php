<?php

declare(strict_types=1);

namespace App\Actions\Charges;

use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;
use App\Services\StaffService;

/**
 * Validate a pasted/uploaded meter round before creating anything. Rows
 * that fail are reported together so the owner can fix the file and retry.
 */
class ImportMeterReadings extends Service
{
    public function __construct(private RecordMeterReadings $record) {}

    /**
     * @param  array<int, array{unit_id: int, lease_id: int, current_reading: string, rate: string, is_reset?: bool}>  $rows
     * @return array{created: int, errors: list<string>}
     */
    public function handle(
        User $actor,
        Organization $organization,
        string $name,
        string $readOn,
        array $rows,
    ): array {
        $errors = [];
        $valid = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $line = $index + 1;

            $lease = Lease::query()
                ->where('organization_id', $organization->id)
                ->where('status', 'active')
                ->with('unit')
                ->find($row['lease_id'] ?? 0);

            if ($lease === null || (int) $lease->unit_id !== (int) $row['unit_id']) {
                $errors[] = "Row {$line}: no active tenancy for that unit.";

                continue;
            }

            if (! $actor->isOwnerOf($organization)) {
                $allowed = app(StaffService::class)->delegatedPropertyIds($actor->membershipFor($organization));

                if (! in_array((int) $lease->property_id, $allowed, true)) {
                    $errors[] = "Row {$line}: unit is outside your delegated properties.";

                    continue;
                }
            }

            $key = $lease->id.'|'.$name.'|'.$readOn;

            if (isset($seen[$key]) || MeterReading::query()
                ->where('lease_id', $lease->id)
                ->where('name', $name)
                ->whereDate('read_on', $readOn)
                ->exists()) {
                $errors[] = "Row {$line}: a {$name} reading already exists for {$lease->unit?->name} on that date.";

                continue;
            }

            $seen[$key] = true;
            $isReset = (bool) ($row['is_reset'] ?? false);
            $previous = $isReset
                ? '0.00'
                : (MeterReading::query()
                    ->where('lease_id', $lease->id)
                    ->where('name', $name)
                    ->orderByDesc('read_on')
                    ->orderByDesc('id')
                    ->value('current_reading') ?? '0.00');
            $current = number_format((float) $row['current_reading'], 2, '.', '');
            $rate = number_format((float) $row['rate'], 2, '.', '');

            if (! $isReset && bccomp($current, (string) $previous, 2) === -1) {
                $errors[] = "Row {$line}: current reading for {$lease->unit?->name} is below {$previous}.";

                continue;
            }

            if (bccomp(bcmul(bcsub($current, (string) $previous, 2), $rate, 2), '0', 2) !== 1) {
                $errors[] = "Row {$line}: reading for {$lease->unit?->name} produces no billable amount.";

                continue;
            }

            $valid[] = [
                'unit_id' => (int) $row['unit_id'],
                'lease_id' => (int) $row['lease_id'],
                'current_reading' => $current,
                'rate' => $rate,
                'is_reset' => $isReset,
            ];
        }

        if ($errors !== []) {
            return ['created' => 0, 'errors' => $errors];
        }

        try {
            $created = $this->record->handle($actor, $organization, $name, $readOn, $valid);
        } catch (\Throwable $exception) {
            return ['created' => 0, 'errors' => [$exception->getMessage()]];
        }

        return ['created' => $created, 'errors' => []];
    }
}
