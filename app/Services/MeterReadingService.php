<?php

namespace App\Services;

use App\Enums\SubPermissionKey;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\MeterService;
use App\Models\MeterServiceOverride;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Read models for the Simple meter round: the active units with their last
 * reading per service, and the reading history with month/unit filters.
 */
class MeterReadingService extends Service
{
    public function __construct(private StaffService $staff) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(
        User $user,
        Organization $organization,
        ?int $year = null,
        ?int $month = null,
        ?int $unitId = null,
    ): array {
        $now = CarbonImmutable::now();
        $year = $year ?? (int) $now->year;
        $month = max(1, min(12, $month ?? (int) $now->month));
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $end = $start->endOfMonth();
        $propertyIds = $this->propertyIds($user, $organization);

        $leases = $propertyIds === []
            ? collect()
            : Lease::query()
                ->whereIn('property_id', $propertyIds)
                ->where('status', 'active')
                ->where(function ($query): void {
                    $query->whereNull('ends_at')
                        ->orWhereDate('ends_at', '>=', now()->toDateString());
                })
                ->with(['unit:id,name,property_id', 'person:id,first_name,last_name', 'property:id,name'])
                ->orderBy('unit_id')
                ->get();

        $latest = MeterReading::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->orderByDesc('read_on')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (MeterReading $reading): string => $reading->lease_id.'|'.$reading->name)
            ->groupBy('lease_id');

        $units = $leases->map(function (Lease $lease) use ($latest): array {
            $last = $latest->get($lease->id, collect());

            return [
                'lease_id' => $lease->id,
                'unit_id' => $lease->unit_id,
                'property_id' => $lease->property_id,
                'unit_name' => $lease->unit?->name,
                'property_name' => $lease->property?->name,
                'tenant_name' => $lease->person?->full_name,
                'currency' => (string) ($lease->currency ?? 'KES'),
                'last_readings' => $last->mapWithKeys(fn (MeterReading $reading): array => [
                    $reading->name => [
                        'current_reading' => $reading->current_reading,
                        'rate' => $reading->rate,
                    ],
                ])->all(),
            ];
        })->values()->all();

        $services = MeterService::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get()
            ->map(fn (MeterService $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'unit_of_measure' => $service->unit_of_measure,
                'default_rate' => $service->default_rate,
                'is_active' => $service->is_active,
            ])
            ->all();

        $properties = Property::query()
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $overrides = MeterServiceOverride::query()
            ->whereIn('property_id', $propertyIds)
            ->get()
            ->keyBy(fn (MeterServiceOverride $override): string => $override->property_id.'|'.$override->meter_service_id);

        $propertyServices = $properties
            ->mapWithKeys(function (Property $property) use ($services, $overrides): array {
                $rows = collect($services)->map(function (array $service) use ($property, $overrides): array {
                    $override = $overrides->get($property->id.'|'.$service['id']);

                    return [
                        ...$service,
                        'unit_of_measure' => $override?->unit_of_measure ?: $service['unit_of_measure'],
                        'default_rate' => $override?->default_rate ?? $service['default_rate'],
                        'is_active' => $override?->is_active ?? $service['is_active'],
                    ];
                })->values()->all();

                return [$property->id => $rows];
            })
            ->all();

        $history = MeterReading::query()
            ->where('organization_id', $organization->id)
            ->whereIn('lease_id', $leases->modelKeys())
            ->when($unitId !== null, fn ($query) => $query->where('unit_id', $unitId))
            ->whereBetween('read_on', [$start->toDateString(), $end->toDateString()])
            ->with(['unit:id,name', 'lease.person:id,first_name,last_name'])
            ->orderByDesc('read_on')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (MeterReading $reading): array => [
                'id' => $reading->id,
                'date' => $reading->read_on?->toDateString(),
                'name' => $reading->name,
                'unit_name' => $reading->unit?->name,
                'tenant_name' => $reading->lease?->person?->full_name,
                'previous_reading' => $reading->previous_reading,
                'current_reading' => $reading->current_reading,
                'is_reset' => $reading->is_reset,
                'consumption' => $reading->consumption,
                'rate' => $reading->rate,
                'amount' => $reading->amount,
                'currency' => $reading->currency,
            ])
            ->all();

        $unitOptions = collect($units)
            ->map(fn (array $unit): array => [
                'id' => $unit['unit_id'],
                'label' => trim(($unit['unit_name'] ?? 'Unit').' · '.($unit['property_name'] ?? '')),
            ])
            ->unique('id')
            ->values()
            ->all();

        $names = MeterReading::query()
            ->where('organization_id', $organization->id)
            ->distinct()
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'currency' => (string) ($organization->settings['currency'] ?? 'KES'),
            'period' => [
                'year' => $year,
                'month' => $month,
                'label' => $start->translatedFormat('F Y'),
            ],
            'today' => CarbonImmutable::today()->toDateString(),
            'units' => $units,
            'history' => $history,
            'unit_options' => $unitOptions,
            'service_names' => array_values(array_unique([...$names, 'Water', 'Electricity', 'Gas'])),
            'services' => $services,
            'properties' => $properties->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
            ])->all(),
            'property_services' => $propertyServices,
            'overrides' => $overrides->map(fn (MeterServiceOverride $override): array => [
                'property_id' => $override->property_id,
                'meter_service_id' => $override->meter_service_id,
                'unit_of_measure' => $override->unit_of_measure,
                'default_rate' => $override->default_rate,
                'is_active' => $override->is_active,
            ])->values()->all(),
            'filters' => ['unit_id' => $unitId],
            'can_manage_services' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::PaymentManage),
            'can_record' => $user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::LeaseManage),
        ];
    }

    /**
     * @return list<int>
     */
    private function propertyIds(User $user, Organization $organization): array
    {
        if ($user->isOwnerOf($organization)) {
            return $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return array_values(array_map(
            'intval',
            $this->staff->delegatedPropertyIds($user->membershipFor($organization)),
        ));
    }
}
