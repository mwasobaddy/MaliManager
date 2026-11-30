<?php

namespace App\Services;

use App\Actions\Expenses\Concerns\ExpenseHelpers;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\DeleteExpense;
use App\Actions\Expenses\UpdateExpense;
use App\Models\Expense;
use App\Models\LandParcel;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;

/**
 * Records money spent against an asset (Property or LandParcel).
 * Receipts are attached by the controller after the service call,
 * following the established media pattern.
 */
class ExpenseService extends Service
{
    use ExpenseHelpers;

    /**
     * Validate that the target asset belongs to the organization and
     * normalize the expenseable target.
     *
     * @param  array<string, mixed>  $data
     * @return array{asset: Property|LandParcel, unitId: ?int}
     */
    public function resolveTarget(User $actor, array $data): array
    {
        $type = $data['expenseable_type'];
        $id = (int) $data['expenseable_id'];

        $assetClass = match ($type) {
            'property' => Property::class,
            'land_parcel' => LandParcel::class,
            default => abort(422, 'Invalid expense target.'),
        };

        /** @var Property|LandParcel|null $asset */
        $asset = $assetClass::query()->find($id);

        if (! $asset || $asset->organization_id !== ($data['organization_id'] ?? null)) {
            abort(422, 'The selected asset does not belong to this organization.');
        }

        $unitId = null;

        if ($asset instanceof Property && ! empty($data['unit_id'])) {
            $unit = $asset->units()->whereKey((int) $data['unit_id'])->first();
            abort_unless($unit, 422, 'The selected unit does not belong to this property.');

            $unitId = $unit->id;
        }

        return ['asset' => $asset, 'unitId' => $unitId];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, int $organizationId, array $data): Expense
    {
        return app(CreateExpense::class)->handle($actor, $organizationId, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, User $actor, array $data): Expense
    {
        return app(UpdateExpense::class)->handle($expense, $actor, $data);
    }

    public function softDelete(Expense $expense): void
    {
        app(DeleteExpense::class)->handle($expense);
    }

    /**
     * Monthly budget watch per property: budget from property settings,
     * spent month-to-date counting approved and paid expenses (pending
     * rows are uncommitted, so they never trip the flag). Unit-level
     * rows roll up through their unit's property. Single-currency
     * comparison: the budget and the spend are both read as booked.
     *
     * @param  list<int>|null  $propertyIds
     * @return list<array{property_id: int, property_name: string, budget: string|null, spent_mtd: string, over: bool}>
     */
    public function budgetWatch(int $organizationId, ?array $propertyIds = null): array
    {
        $properties = Property::query()
            ->where('organization_id', $organizationId)
            ->when($propertyIds !== null, fn ($query) => $query->whereIn('id', $propertyIds))
            ->orderBy('name')
            ->get(['id', 'name', 'settings']);

        if ($properties->isEmpty()) {
            return [];
        }

        $ids = $properties->map(fn (Property $property): int => $property->id)->all();
        $unitProperty = Unit::query()
            ->whereIn('property_id', $ids)
            ->pluck('property_id', 'id')
            ->map(fn ($propertyId): int => (int) $propertyId)
            ->all();

        $monthStart = now()->startOfMonth()->toDateString();

        $rows = Expense::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['approved', 'paid'])
            ->whereDate('spent_on', '>=', $monthStart)
            ->where(function ($query) use ($ids, $unitProperty): void {
                $query->where(function ($direct) use ($ids): void {
                    $direct->where('expenseable_type', Property::class)
                        ->whereIn('expenseable_id', $ids);
                })->orWhereIn('unit_id', array_keys($unitProperty));
            })
            ->get(['expenseable_type', 'expenseable_id', 'unit_id', 'amount']);

        $spent = [];
        foreach ($rows as $row) {
            $propertyId = $row->unit_id !== null
                ? ($unitProperty[$row->unit_id] ?? null)
                : ((int) $row->expenseable_id ?: null);

            if ($propertyId === null || ! in_array($propertyId, $ids, true)) {
                continue;
            }

            $spent[$propertyId] = bcadd($spent[$propertyId] ?? '0.00', number_format((float) $row->amount, 2, '.', ''), 2);
        }

        return $properties->map(fn (Property $property): array => [
            'property_id' => $property->id,
            'property_name' => $property->name,
            'budget' => isset($property->settings['monthly_budget']) && $property->settings['monthly_budget'] !== null && $property->settings['monthly_budget'] !== ''
                ? number_format((float) $property->settings['monthly_budget'], 2, '.', '')
                : null,
            'spent_mtd' => $spent[$property->id] ?? '0.00',
            'over' => isset($property->settings['monthly_budget']) && $property->settings['monthly_budget'] !== null && $property->settings['monthly_budget'] !== ''
                && bccomp($spent[$property->id] ?? '0.00', number_format((float) $property->settings['monthly_budget'], 2, '.', ''), 2) === 1,
        ])->all();
    }
}
