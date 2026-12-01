<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DestroyOccupantRequest extends FormRequest
{
    /**
     * Enforced by `sub-permission:occupant.delete` on the route; this form is not
     * a second gate. Archiving is reversible from the trash, so no password is asked.
     */
    public function authorize(): bool
    {
        // Enforced by the `sub-permission:occupant.delete` middleware on the route;
        // this form is not a second gate.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
