<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\OrganizationDashboardRequest;
use App\Services\OrganizationDashboardService;
use App\Services\SimpleWorkspaceService;
use App\Support\TenancyContext;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationDashboardController extends Controller
{
    /**
     * The organization-level overview: aggregate stats plus a per-property
     * comparison for the assets the current user can access. Live on the
     * tenant subdomain, side-by-side with the org-level sidebar links.
     */
    public function index(OrganizationDashboardRequest $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $year = $request->integer('year') ?: null;
        $month = $request->integer('month') ?: null;
        $user = $request->user();

        if ($organization->usesSimpleV2()) {
            // A record-only staff member (the caretaker) lands on the day's
            // work, not a portfolio Home they are not allowed to see.
            if ($user !== null
                && ! $user->isOwnerOf($organization)
                && $user->hasSubPermission($organization, SubPermissionKey::PaymentRecord)) {
                return Inertia::render('simple/today', app(SimpleWorkspaceService::class)->today(
                    $user,
                    $organization,
                    $request->integer('pay') ?: null,
                    $request->integer('receipt') ?: null,
                ));
            }

            return Inertia::render('simple/home', app(SimpleWorkspaceService::class)->home(
                $user,
                $organization,
                $year,
                $month,
                $request->integer('pay') ?: null,
                $request->integer('receipt') ?: null,
            ));
        }

        return Inertia::render('organisation/dashboard', app(OrganizationDashboardService::class)->payload(
            $user,
            $organization,
            $year,
            $month,
        ));
    }
}
