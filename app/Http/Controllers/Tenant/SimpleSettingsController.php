<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateLocaleRequest;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SimpleSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $actor = $request->user();
        $isOwner = $actor->isOwnerOf($organization);

        return Inertia::render('simple/settings', [
            'organization' => $organization->only('id', 'name', 'slug'),
            'locale' => $actor->locale ?: 'en',
            'mode' => $organization->mode(),
            'can_manage_payments' => $isOwner,
            'can_manage_team' => $isOwner
                || $actor->hasSubPermission($organization, SubPermissionKey::StaffManage),
            'can_manage_charges' => $isOwner
                || $actor->hasSubPermission($organization, SubPermissionKey::LeaseManage),
            'can_manage_billing' => $isOwner,
            'can_switch_mode' => $isOwner,
        ]);
    }

    public function updateLocale(UpdateLocaleRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'locale' => $request->validated()['locale'],
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('simple.settings.saved')]);

        return back();
    }
}
