<?php

namespace App\Http\Controllers\Tenant;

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

        if ($organization->usesSimpleV2()) {
            return Inertia::render('simple/home', app(SimpleWorkspaceService::class)->home(
                $request->user(),
                $organization,
                $year,
                $month,
                $request->integer('pay') ?: null,
                $request->integer('receipt') ?: null,
            ));
        }

        return Inertia::render('organisation/dashboard', app(OrganizationDashboardService::class)->payload(
            $request->user(),
            $organization,
            $year,
            $month,
        ));
    }
}
