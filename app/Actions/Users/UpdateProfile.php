<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Services\Service;

/**
 * One self-service profile write used by both the central settings page and
 * the tenant shell. Changing the email drops verification, same as before.
 */
class UpdateProfile extends Service
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, array $data): User
    {
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        return $this->save($user);
    }
}
