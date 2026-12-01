<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards DELETE platform/roles/{role}.
 *
 * Trashing a role strips it from every user who holds it, but the row restores
 * from the trash — only permanent removal asks for a password. Deleting is guarded the
 * same way as any other destructive action.
 *
 * Authorization is handled by the `can:deleteRoles` route middleware; whether
 * the role is protected is decided in the controller, which is the only place
 * that knows which row it was handed.
 */
class DestroyRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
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
