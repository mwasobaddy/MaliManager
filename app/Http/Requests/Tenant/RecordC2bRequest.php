<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards the tenant C2B confirmation endpoint. Safaricom posts PascalCase
 * keys with no session, so the route sits outside auth (mirroring the
 * billing M-Pesa callback) and this form validates the envelope shape.
 * c2bPayload() maps the envelope to the snake_case the action consumes.
 */
class RecordC2bRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'TransID' => ['required', 'string', 'max:255'],
            'TransAmount' => ['required', 'numeric', 'min:0.01'],
            'MSISDN' => ['required', 'string', 'max:32'],
            'BillRefNumber' => ['nullable', 'string', 'max:255'],
            'FirstName' => ['nullable', 'string', 'max:255'],
            'MiddleName' => ['nullable', 'string', 'max:255'],
            'LastName' => ['nullable', 'string', 'max:255'],
            'TransTime' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * @return array{trans_id: string, amount: string, msisdn: ?string, bill_ref: ?string, sender: ?string, trans_time: ?string}
     */
    public function c2bPayload(): array
    {
        $validated = $this->validated();

        $sender = trim(implode(' ', array_filter([
            $validated['FirstName'] ?? null,
            $validated['MiddleName'] ?? null,
            $validated['LastName'] ?? null,
        ])));

        return [
            'trans_id' => (string) $validated['TransID'],
            'amount' => number_format((float) $validated['TransAmount'], 2, '.', ''),
            'msisdn' => isset($validated['MSISDN']) ? (string) $validated['MSISDN'] : null,
            'bill_ref' => isset($validated['BillRefNumber']) ? (string) $validated['BillRefNumber'] : null,
            'sender' => $sender === '' ? null : $sender,
            'trans_time' => isset($validated['TransTime']) ? (string) $validated['TransTime'] : null,
        ];
    }
}
