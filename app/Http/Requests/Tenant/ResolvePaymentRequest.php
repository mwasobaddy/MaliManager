<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lease search for the resolve-don't-select payment form. The route gate
 * (payment.manage or payment.record) authorizes; this form only checks
 * the search shape. Delegation scoping happens in the controller.
 */
class ResolvePaymentRequest extends FormRequest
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
            'search' => ['required', 'string', 'max:255'],
        ];
    }
}
