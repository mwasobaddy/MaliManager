<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Leases\AddSimpleCharges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreSimpleChargeRequest;
use App\Http\Requests\Tenant\UpdateSimpleChargeRequest;
use App\Models\LeaseAdditionalCharge;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SimpleChargeController extends Controller
{
    public function index(): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $charges = LeaseAdditionalCharge::query()
            ->where('organization_id', $organization->id)
            ->with(['lease.person:id,first_name,last_name', 'lease.unit:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (LeaseAdditionalCharge $charge): array => [
                'id' => $charge->id,
                'name' => $charge->name,
                'kind' => $charge->kind,
                'amount' => $charge->amount,
                'currency' => $charge->currency,
                'is_active' => $charge->is_active,
                'tenant_name' => $charge->lease?->person?->full_name,
                'unit_name' => $charge->lease?->unit?->name,
                'meta' => $charge->meta,
            ])
            ->all();

        return Inertia::render('simple/charges', [
            'charges' => $charges,
            'currency' => $organization->settings['currency'] ?? 'KES',
        ]);
    }

    public function update(UpdateSimpleChargeRequest $request, LeaseAdditionalCharge $leaseAdditionalCharge): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_unless($organization !== null && $leaseAdditionalCharge->organization_id === $organization->id, 404);

        $data = $request->validated();
        $leaseAdditionalCharge->fill([
            'name' => $data['name'],
            'amount' => $data['amount'],
            'kind' => $data['kind'],
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $leaseAdditionalCharge->is_active,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Charge updated.']);

        return back();
    }

    public function destroy(LeaseAdditionalCharge $leaseAdditionalCharge): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_unless($organization !== null && $leaseAdditionalCharge->organization_id === $organization->id, 404);

        $leaseAdditionalCharge->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Charge removed.']);

        return back();
    }

    public function store(StoreSimpleChargeRequest $request, AddSimpleCharges $add): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $result = $add->handle(
            $request->user(),
            $organization,
            array_map('intval', $request->validated()['unit_ids']),
            $request->validated(),
        );

        Inertia::flash('toast', [
            'type' => $result['created'] > 0 ? 'success' : 'warning',
            'message' => $result['created'] === 1
                ? 'Charge added to 1 unit.'
                : "Charge added to {$result['created']} units".
                    ($result['skipped'] > 0 ? "; {$result['skipped']} vacant skipped." : '.'),
        ]);

        return redirect()->route('tenant.overview');
    }
}
