<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMeterServicesRequest extends FormRequest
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
            'services' => ['required', 'array'],
            'services.*.id' => ['nullable', 'integer', 'min:1'],
            'services.*.name' => ['required', 'string', 'max:64'],
            'services.*.unit_of_measure' => ['required', 'string', 'max:24'],
            'services.*.default_rate' => ['required', 'numeric', 'min:0'],
            'services.*.is_active' => ['nullable', 'boolean'],
        ];
    }
}
