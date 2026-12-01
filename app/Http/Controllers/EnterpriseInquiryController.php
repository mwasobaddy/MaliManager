<?php

namespace App\Http\Controllers;

use App\Actions\Enterprise\RequestEnterpriseCall;
use App\Http\Requests\RequestEnterpriseCallRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Enterprise callback requests: the concierge tier has no checkout
 * button, so owners leave a number and ops calls back to scope the
 * isolated database and custom domain.
 */
class EnterpriseInquiryController extends Controller
{
    public function store(RequestEnterpriseCallRequest $request, RequestEnterpriseCall $action): RedirectResponse
    {
        $organization = $request->user()->organizations()
            ->wherePivot('is_owner', true)
            ->orderByDesc('organizations.created_at')
            ->first();

        abort_if($organization === null, 422, 'Create an organization first.');

        $action->handle(
            $organization,
            $request->user(),
            $request->filled('phone') ? trim((string) $request->input('phone')) : null,
            $request->filled('notes') ? trim((string) $request->input('notes')) : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thanks — we will call you about the enterprise tier.']);

        return back();
    }
}
