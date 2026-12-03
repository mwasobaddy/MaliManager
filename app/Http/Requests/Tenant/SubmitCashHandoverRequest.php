<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class SubmitCashHandoverRequest extends FormRequest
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
            'counted_total' => ['required', 'numeric', 'min:0'],
            'offline_cash_total' => ['nullable', 'numeric', 'min:0'],
            'offline_recorded_total' => ['nullable', 'numeric', 'min:0'],
            'offline_payment_count' => ['nullable', 'integer', 'min:0'],
            'offline_client_uuids' => ['nullable', 'array'],
            'offline_client_uuids.*' => ['uuid'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
