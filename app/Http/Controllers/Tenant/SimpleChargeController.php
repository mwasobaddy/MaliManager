<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Leases\AddSimpleCharges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreSimpleChargeRequest;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SimpleChargeController extends Controller
{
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
