<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class RecordMeterReadingsRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:64'],
            'read_on' => ['required', 'date'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.lease_id' => ['required', 'integer', 'min:1'],
            'rows.*.unit_id' => ['required', 'integer', 'min:1'],
            'rows.*.current_reading' => ['required', 'numeric', 'min:0'],
            'rows.*.rate' => ['required', 'numeric', 'min:0.01'],
            'rows.*.is_reset' => ['nullable', 'boolean'],
        ];
    }
}
