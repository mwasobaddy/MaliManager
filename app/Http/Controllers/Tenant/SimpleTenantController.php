<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\SimpleWorkspaceService;
use App\Support\TenancyContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Simple workspace's tenant book: active tenancies across every house
 * the actor can see. The Pro product keeps occupants property-scoped; the
 * Simple lens starts from "who is renting from me?" instead.
 */
class SimpleTenantController extends Controller
{
    public function index(Request $request, SimpleWorkspaceService $workspace): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $user = $request->user();
        abort_if($user === null, 403);

        return Inertia::render('simple/tenants', $workspace->tenants(
            $user,
            $organization,
            $request->string('search')->trim()->toString(),
            $request->integer('move') ?: null,
        ));
    }
}
