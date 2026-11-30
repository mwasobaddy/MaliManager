<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards the one-screen utility bill posting. Either a total split
 * equally across the property's occupied leases, or a fixed amount per
 * occupied lease — the route gate (lease.manage) authorizes, the action
 * resolves who is occupied.
 */
class SplitUtilityBillRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'mode' => ['required', 'string', Rule::in(['equal', 'fixed'])],
            'total' => ['required_if:mode,equal', 'nullable', 'numeric', 'min:0.01'],
            'amount' => ['required_if:mode,fixed', 'nullable', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'gl_code' => ['nullable', 'string', 'max:32'],
        ];
    }
}
