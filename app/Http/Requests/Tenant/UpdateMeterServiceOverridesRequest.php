<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMeterServiceOverridesRequest extends FormRequest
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
            'property_id' => ['required', 'integer', 'min:1'],
            'services' => ['required', 'array'],
            'services.*.meter_service_id' => ['required', 'integer', 'min:1'],
            'services.*.unit_of_measure' => ['nullable', 'string', 'max:24'],
            'services.*.default_rate' => ['nullable', 'numeric', 'min:0'],
            'services.*.is_active' => ['nullable', 'boolean'],
        ];
    }
}
