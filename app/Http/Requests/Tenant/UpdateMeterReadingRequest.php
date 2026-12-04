<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMeterReadingRequest extends FormRequest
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
            'current_reading' => ['required', 'numeric', 'min:0'],
            'rate' => ['required', 'numeric', 'min:0.01'],
            'read_on' => ['required', 'date'],
            'is_reset' => ['nullable', 'boolean'],
        ];
    }
}
