<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Billing\InitiateMpesaPayment;
use App\Models\Lease;
use App\Models\RentPaymentIntent;
use App\Models\User;
use App\Services\BillingService;
use App\Services\RentArrearsService;
use App\Services\Service;
use App\Services\TenantMpesaClientFactory;
use Illuminate\Support\Str;

/**
 * Sends a rent STK push to the tenant's phone. The intent is persisted
 * before Daraja is called so the async callback can correlate by
 * CheckoutRequestID and create exactly one Payment.
 */
class InitiateRentStk extends Service
{
    public function __construct(
        private TenantMpesaClientFactory $clients,
        private BillingService $billing,
        private RentArrearsService $arrears,
    ) {}

    public function handle(Lease $lease, User $actor, string $phone, ?string $amount = null): RentPaymentIntent
    {
        abort_unless($lease->status === 'active' && $lease->isActive(), 422, 'This tenancy is not active.');

        $balance = $this->arrears->balanceFor($lease);
        $outstanding = $balance['outstanding'];

        abort_unless(bccomp($outstanding, '0', 2) === 1, 422, 'There is nothing outstanding on this tenancy.');

        $setting = $lease->organization->mpesaSetting;

        if ($setting === null || ! $setting->isConfigured()) {
            throw new \DomainException('Mobile payments are not configured yet. Pay using the details shown.');
        }

        $shortcode = (string) $setting->shortcode;

        $normalized = InitiateMpesaPayment::normalizePhone($phone);

        abort_unless(preg_match('/^254[17]\d{8}$/', $normalized) === 1, 422, 'Enter a valid M-Pesa phone number.');

        $requested = $amount !== null && trim($amount) !== ''
            ? number_format((float) $amount, 2, '.', '')
            : $outstanding;

        abort_unless(bccomp($requested, '0', 2) === 1, 422, 'Enter an amount to pay.');
        abort_if(
            bccomp($requested, $outstanding, 2) === 1,
            422,
            'The amount cannot be more than the outstanding balance.',
        );

        $minor = (int) round((float) $requested);

        abort_unless($minor >= 1, 422, 'The amount is below the M-Pesa minimum.');

        $callback = $this->billing->callbackUrl($lease->organization, 'tenant.payments.stk.callback');
        $reference = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', (string) ($lease->unit?->name ?? 'RENT'.$lease->id)) ?: 'RENT'.$lease->id, 12, ''));

        $intent = $this->save(new RentPaymentIntent([
            'organization_id' => $lease->organization_id,
            'lease_id' => $lease->id,
            'occupant_id' => $lease->occupant_id,
            'user_id' => $actor->id,
            'amount' => $requested,
            'currency' => $lease->currency ?? 'KES',
            'phone' => $normalized,
            'status' => RentPaymentIntent::STATUS_PENDING,
        ]));

        $response = $this->clients->for($lease->organization)->stkPush([
            'BusinessShortCode' => $shortcode,
            'Amount' => $minor,
            'PhoneNumber' => $normalized,
            'CallBackURL' => $callback,
            'AccountReference' => $reference,
            'TransactionDesc' => 'Rent',
        ]);

        if (! $response->isSuccessful()) {
            $this->save($intent->fill([
                'status' => RentPaymentIntent::STATUS_FAILED,
                'result_description' => $response->getResponseDescription() ?: 'The payment request was not accepted.',
            ]));

            throw new \DomainException($response->getResponseDescription() ?: 'The payment request was not accepted. Please try again.');
        }

        return $this->save($intent->fill([
            'checkout_request_id' => $response->getData()->CheckoutRequestID ?? null,
            'merchant_request_id' => $response->getData()->MerchantRequestID ?? null,
        ]));
    }
}
