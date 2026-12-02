<?php

declare(strict_types=1);

namespace App\Actions\Properties;

use App\Models\Property;
use App\Models\User;
use App\Services\Service;

/**
 * Add a batch of units from the Simple sheet. Each row goes through the
 * single-unit action so plan limits, currency and numbering rules stay in
 * one place; the batch is one transaction.
 */
class BulkAddUnits extends Service
{
    /**
     * @param  array<int, array<string, mixed>>  $units
     */
    public function handle(Property $property, User $actor, array $units): int
    {
        return $this->transaction(function () use ($property, $actor, $units): int {
            foreach ($units as $unit) {
                app(AddPropertyUnit::class)->handle($property, $actor, $unit);
            }

            return count($units);
        });
    }
}
