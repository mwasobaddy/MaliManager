<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateMeterServiceOverridesRequest;
use App\Http\Requests\Tenant\UpdateMeterServicesRequest;
use App\Models\MeterService;
use App\Models\MeterServiceOverride;
use App\Models\Property;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MeterServiceController extends Controller
{
    public function update(UpdateMeterServicesRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        foreach ($request->validated()['services'] as $row) {
            $service = isset($row['id'])
                ? MeterService::query()->where('organization_id', $organization->id)->find($row['id'])
                : MeterService::query()->firstOrNew([
                    'organization_id' => $organization->id,
                    'name' => $row['name'],
                ]);

            abort_if($service === null, 404);

            $service->fill([
                'name' => $row['name'],
                'unit_of_measure' => $row['unit_of_measure'],
                'default_rate' => number_format((float) $row['default_rate'], 2, '.', ''),
                'is_active' => (bool) ($row['is_active'] ?? false),
            ])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Meter services saved.']);

        return back();
    }

    public function updateOverrides(UpdateMeterServiceOverridesRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $property = Property::query()
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $request->validated()['property_id']);

        foreach ($request->validated()['services'] as $row) {
            $service = MeterService::query()
                ->where('organization_id', $organization->id)
                ->findOrFail((int) $row['meter_service_id']);

            $unit = filled($row['unit_of_measure'] ?? null) ? $row['unit_of_measure'] : null;
            $rate = isset($row['default_rate']) && $row['default_rate'] !== ''
                ? number_format((float) $row['default_rate'], 2, '.', '')
                : null;
            $active = array_key_exists('is_active', $row) && $row['is_active'] !== null
                ? (bool) $row['is_active']
                : null;

            $override = MeterServiceOverride::query()
                ->where('property_id', $property->id)
                ->where('meter_service_id', $service->id)
                ->first();

            if ($unit === null && $rate === null && $active === null) {
                $override?->delete();

                continue;
            }

            MeterServiceOverride::query()->updateOrCreate(
                ['property_id' => $property->id, 'meter_service_id' => $service->id],
                [
                    'organization_id' => $organization->id,
                    'unit_of_measure' => $unit,
                    'default_rate' => $rate,
                    'is_active' => $active,
                ],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Property overrides saved.']);

        return back();
    }
}
