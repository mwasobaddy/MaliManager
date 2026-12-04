<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateMeterServicesRequest;
use App\Models\MeterService;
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
}
