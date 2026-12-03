<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\PaymentPlans\CreatePaymentPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StorePaymentPlanRequest;
use App\Models\Lease;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class PaymentPlanController extends Controller
{
    public function store(StorePaymentPlanRequest $request, CreatePaymentPlan $create): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $lease = Lease::query()
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $request->validated()['lease_id']);

        $create->handle(
            $request->user(),
            $organization,
            $lease,
            (int) $request->validated()['installments'],
            (string) $request->validated()['starts_on'],
            $request->validated()['note'] ?? null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment plan created.']);

        return back();
    }
}
