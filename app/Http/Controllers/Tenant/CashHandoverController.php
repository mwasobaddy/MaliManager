<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Handovers\AcknowledgeCashHandover;
use App\Actions\Handovers\SubmitCashHandover;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\SubmitCashHandoverRequest;
use App\Models\CashHandover;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CashHandoverController extends Controller
{
    public function store(SubmitCashHandoverRequest $request, SubmitCashHandover $submit): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $submit->handle($request->user(), $organization, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Day closed. The owner can see your handover.']);

        return redirect()->route('tenant.overview');
    }

    public function acknowledge(CashHandover $handover, AcknowledgeCashHandover $acknowledge): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $acknowledge->handle($handover, request()->user(), $organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Handover acknowledged.']);

        return back();
    }
}
