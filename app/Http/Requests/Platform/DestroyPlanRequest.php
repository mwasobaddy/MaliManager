<?php

namespace App\Http\Requests\Platform;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DestroyPlanRequest extends FormRequest
{
    /**
     * Authorization is handled by the `can:deletePlans` route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Deleting a pricing tier changes what an organization can be sold, so it
     * archives instead of erasing, so it asks for no password; permanent
     * removal happens from the trash with a password.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
