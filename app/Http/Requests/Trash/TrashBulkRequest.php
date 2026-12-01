<?php

namespace App\Http\Requests\Trash;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bulk trash mutation: module plus row ids. Restore and soft-delete are
 * reversible from the trash, so no password is asked; permanent removal
 * uses TrashDestroyRequest instead.
 *
 * The route middleware owns authorization (tenant delete gates filter
 * the modules, platform delete gates filter theirs); the per-row tier
 * check happens in the action, so a forged id only yields a "not
 * found in your trash" skip, never another actor's row.
 */
class TrashBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'module' => ['required', 'string', 'max:64'],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
