<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards the organization expense settings. Null threshold means no
 * approval step: everything releases on log, as before.
 */
class UpdateExpenseSettingsRequest extends FormRequest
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
            'approval_threshold' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
