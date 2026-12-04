<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Payments\RecordMpesaC2b;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\RecordC2bRequest;
use App\Support\TenancyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * Safaricom C2B (paybill) confirmation endpoint. The organization registers
 * its own subdomain URL as the paybill callback in Daraja, so tenancy
 * resolves from the domain. No session exists here: the payload alone
 * authenticates intent, and the UNIQUE mpesa_receipt makes retries safe.
 * Always 200s — Safaricom retries anything else, which would re-ingest.
 */
class C2bController extends Controller
{
    public function store(RecordC2bRequest $request, RecordMpesaC2b $record): JsonResponse
    {
        try {
            $record->handle(TenancyContext::organization()?->id, $request->c2bPayload());
        } catch (\Throwable $exception) {
            Log::error('C2B confirmation failed.', [
                'organization_id' => TenancyContext::organization()?->id,
                'trans_id' => $request->validated()['TransID'] ?? null,
                'error' => $exception->getMessage(),
            ]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Daraja validation hook. The app accepts every C2B payment into the
     * suspense queue and matches it afterwards, so validation always lets
     * the payment through.
     */
    public function validate(): JsonResponse
    {
        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
    }
}
