<?php

namespace App\Http\Requests\Trash;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Permanent removal from the trash (force-delete one or many rows).
 * Irreversible, so the actor proves ownership twice: the action
 * restricts permanent deletes to owners and platform admins, and this
 * request verifies the current password on top.
 */
class TrashDestroyRequest extends TrashBulkRequest
{
    use PasswordValidationRules;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'password' => $this->currentPasswordRules(),
        ]);
    }
}
