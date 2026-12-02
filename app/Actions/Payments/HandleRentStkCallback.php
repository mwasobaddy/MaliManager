<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\RentPaymentIntent;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\Service;
use Botnetdobbs\Mpesa\Contracts\CallbackProcessor;
use Illuminate\Http\Request;

/**
 * Applies a Daraja STK callback to a rent intent. The callback is
 * idempotent: a succeeded intent is acknowledged without creating a second
 * Payment. Failures are recorded on the intent, never bounced back.
 */
class HandleRentStkCallback extends Service
{
    public function __construct(private CallbackProcessor $callbacks) {}

    public function handle(Request $request): ?RentPaymentIntent
    {
        $result = $this->callbacks->handle($request);
        $callback = $result->getData()->Body->stkCallback ?? null;

        if ($callback === null || ! isset($callback->CheckoutRequestID)) {
            logger()->warning('Rent STK received an unrecognized callback.');

            return null;
        }

        $intent = RentPaymentIntent::query()
            ->where('checkout_request_id', $callback->CheckoutRequestID)
            ->first();

        if ($intent === null) {
            logger()->warning('Rent STK callback for an unknown checkout request.', [
                'checkout_request_id' => $callback->CheckoutRequestID,
            ]);

            return null;
        }

        if ($intent->isSucceeded()) {
            return $intent;
        }

        if (! $result->isSuccessful()) {
            return $this->save($intent->fill([
                'status' => RentPaymentIntent::STATUS_FAILED,
                'result_code' => (string) ($callback->ResultCode ?? ''),
                'result_description' => (string) ($callback->ResultDesc ?? 'Failed'),
            ]));
        }

        return $this->transaction(function () use ($intent, $callback) {
            $receipt = $this->receiptNumber($callback);
            $user = $intent->user ?? User::query()->where('person_id', $intent->lease->person_id)->first();

            abort_if($user === null, 500, 'No user is linked to this rent intent.');

            $payment = app(PaymentService::class)->create($user, $intent->organization_id, [
                'lease_id' => $intent->lease_id,
                'amount' => $intent->amount,
                'currency' => $intent->currency,
                'paid_on' => today()->toDateString(),
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'method' => 'mpesa',
                'reference' => $receipt,
                'mpesa_receipt' => $receipt,
                'status' => 'received',
                'type' => 'rent',
            ]);

            return $this->save($intent->fill([
                'status' => RentPaymentIntent::STATUS_SUCCEEDED,
                'payment_id' => $payment->id,
                'mpesa_receipt' => $receipt,
                'result_code' => '0',
                'result_description' => (string) ($callback->ResultDesc ?? 'Success'),
            ]));
        });
    }

    private function receiptNumber(object $callback): ?string
    {
        $items = $callback->CallbackMetadata->Item ?? [];

        foreach (is_array($items) ? $items : [] as $item) {
            if (($item->Name ?? null) === 'MpesaReceiptNumber') {
                return (string) $item->Value;
            }
        }

        return null;
    }
}
