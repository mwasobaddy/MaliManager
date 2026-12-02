<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMpesaCredentialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Secrets are optional after the first save: an owner can change the
     * shortcode without retyping keys that are already encrypted.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'environment' => ['required', Rule::in(['sandbox', 'live'])],
            'shortcode' => ['required', 'string', 'max:20'],
            'shortcode_type' => ['required', Rule::in(['paybill', 'till'])],
            'consumer_key' => ['nullable', 'string', 'max:255'],
            'consumer_secret' => ['nullable', 'string', 'max:255'],
            'passkey' => ['nullable', 'string', 'max:255'],
        ];
    }
}
