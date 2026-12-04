<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Billing\UpdatePaymentDetails;
use App\Actions\Organizations\RegisterC2bUrls;
use App\Actions\Organizations\UpdateMpesaCredentials;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateMpesaCredentialsRequest;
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
            'stk_available' => $organization->mpesaSetting?->isConfigured() ?? false,
            'mpesa' => [
                'environment' => $organization->mpesaSetting?->environment ?? 'sandbox',
                'shortcode' => $organization->mpesaSetting?->shortcode,
                'shortcode_type' => $organization->mpesaSetting?->shortcode_type ?? 'paybill',
                'configured' => $organization->mpesaSetting?->isConfigured() ?? false,
                'c2b_registered' => $organization->mpesaSetting?->c2bRegistered() ?? false,
                'c2b_status' => $organization->mpesaSetting?->c2b_registration_status,
                'c2b_message' => $organization->mpesaSetting?->c2b_registration_message,
                'c2b_registered_at' => $organization->mpesaSetting?->c2b_registered_at?->toDateTimeString(),
                'c2b_confirmation_url' => $organization->mpesaSetting?->c2b_confirmation_url,
                'c2b_validation_url' => $organization->mpesaSetting?->c2b_validation_url,
            ],
        ]);
    }

    public function update(UpdatePaymentDetailsRequest $request, UpdatePaymentDetails $update): RedirectResponse
    {
        $organization = $this->ownedOrganization();

        $update->handle($organization, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment details saved.']);

        return back();
    }

    public function updateMpesa(UpdateMpesaCredentialsRequest $request, UpdateMpesaCredentials $update): RedirectResponse
    {
        $organization = $this->ownedOrganization();

        $update->handle($organization, $request->user(), $request->validated());

        $registration = app(RegisterC2bUrls::class)->handle($organization->refresh());

        Inertia::flash('toast', [
            'type' => $registration['ok'] ? 'success' : 'warning',
            'message' => $registration['ok']
                ? 'M-Pesa credentials saved and C2B URLs registered.'
                : 'M-Pesa credentials saved, but C2B registration failed: '.$registration['message'],
        ]);

        return back();
    }

    public function registerC2b(RegisterC2bUrls $register): RedirectResponse
    {
        $organization = $this->ownedOrganization();
        $result = $register->handle($organization);

        Inertia::flash('toast', [
            'type' => $result['ok'] ? 'success' : 'error',
            'message' => $result['ok'] ? 'C2B URLs registered.' : $result['message'],
        ]);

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
