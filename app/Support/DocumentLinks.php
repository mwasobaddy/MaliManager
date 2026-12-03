<?php

namespace App\Support;

use App\Models\Lease;
use App\Models\Payment;
use Illuminate\Support\Facades\URL;

/**
 * Expiring, signed links for documents a landlord sends over WhatsApp.
 * The recipient does not need an account; the signature is the grant.
 */
class DocumentLinks
{
    public const EXPIRES_DAYS = 7;

    public static function receipt(Payment $payment): string
    {
        return URL::temporarySignedRoute(
            'shared.receipts.show',
            now()->addDays(self::EXPIRES_DAYS),
            ['payment' => $payment->id],
        );
    }

    public static function agreement(Lease $lease): string
    {
        return URL::temporarySignedRoute(
            'shared.agreements.show',
            now()->addDays(self::EXPIRES_DAYS),
            ['lease' => $lease->id],
        );
    }
}
