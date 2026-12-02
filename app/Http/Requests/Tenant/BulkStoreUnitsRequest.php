<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Simple "add units" sheet: names and rents only. Photos, types and
 * charge assignments stay on the Pro unit sheet.
 */
class BulkStoreUnitsRequest extends FormRequest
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
            'units' => ['required', 'array', 'min:1', 'max:100'],
            'units.*.name' => ['required', 'string', 'max:255'],
            'units.*.rent_amount' => ['nullable', 'numeric', 'min:0'],
            'units.*.rent_frequency' => ['required', 'string', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
        ];
    }
}
