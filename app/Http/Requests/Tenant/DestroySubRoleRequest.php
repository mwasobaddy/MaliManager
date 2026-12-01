<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

class DestroySubRoleRequest extends FormRequest
{
    /**
     * Enforced by `sub-permission:role.manage` on the route; this form is not a
     * second gate. Archiving is reversible from the trash, so no password is asked.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
