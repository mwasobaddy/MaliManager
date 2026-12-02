<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Billing\UpdatePaymentDetails;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdatePaymentDetailsRequest;
use App\Models\Organization;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner-facing payment instructions for the Simple workspace. The same
 * settings already power the tenant portal and rent reminders; this is the
 * dedicated door instead of a section inside plan billing.
 */
class SimplePaymentSetupController extends Controller
{
    public function show(): Response
    {
        $organization = $this->ownedOrganization();

        return Inertia::render('simple/payment-setup', [
            'organization' => $organization->only('id', 'name', 'slug'),
            'payment_details' => $organization->paymentDetails(),
            'stk_available' => (string) config('services.mpesa.shortcode') !== '',
        ]);
    }

    public function update(UpdatePaymentDetailsRequest $request, UpdatePaymentDetails $update): RedirectResponse
    {
        $organization = $this->ownedOrganization();

        $update->handle($organization, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment details saved.']);

        return back();
    }

    private function ownedOrganization(): Organization
    {
        $organization = TenancyContext::organization();
        $user = request()->user();

        abort_if($organization === null, 404);
        abort_unless($user !== null && $user->isOwnerOf($organization), 403);

        return $organization;
    }
}
