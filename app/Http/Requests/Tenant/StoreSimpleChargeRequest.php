<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSimpleChargeRequest extends FormRequest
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
            'unit_ids' => ['required', 'array', 'min:1', 'max:200'],
            'unit_ids.*' => ['integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'string', Rule::in(['fixed', 'one_time', 'metered'])],
            'amount' => ['required_unless:kind,metered', 'nullable', 'numeric', 'min:0.01'],
            'previous_reading' => ['required_if:kind,metered', 'nullable', 'numeric', 'min:0'],
            'current_reading' => ['required_if:kind,metered', 'nullable', 'numeric', 'gte:previous_reading'],
            'rate' => ['required_if:kind,metered', 'nullable', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
        ];
    }
}
