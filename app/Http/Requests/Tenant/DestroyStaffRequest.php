<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DestroyStaffRequest extends FormRequest
{
    /**
     * Enforced by `sub-permission:staff.delete` on the route; this form is not a
     * second gate. Archiving is reversible from the trash, so no password is asked.
     */
    public function authorize(): bool
    {
        // Enforced by the `sub-permission:staff.delete` middleware on the route;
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
