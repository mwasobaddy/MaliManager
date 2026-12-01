<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DestroyUnitRequest extends FormRequest
{
    /**
     * Enforced by `sub-permission:unit.delete` on the route; this form is not
     * a second gate. Archiving is reversible from the trash, so no password is asked. Occupancy is refused in the action, not here, so
     * the 422 carries the unit's state rather than a form error.
     */
    public function authorize(): bool
    {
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
