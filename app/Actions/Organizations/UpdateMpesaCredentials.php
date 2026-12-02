<?php

declare(strict_types=1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationMpesaSetting;
use App\Models\User;
use App\Services\Service;

/**
 * Store a landlord's own Daraja credentials for rent STK. Secrets are
 * encrypted by the model cast; blank secret fields on a later save keep the
 * existing values instead of wiping them.
 */
class UpdateMpesaCredentials extends Service
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Organization $organization, User $actor, array $data): OrganizationMpesaSetting
    {
        $existing = $organization->mpesaSetting;

        $secretFields = ['consumer_key', 'consumer_secret', 'passkey'];
        $provided = array_filter($secretFields, fn (string $key): bool => filled($data[$key] ?? null));

        abort_if(
            $existing === null && count($provided) < 3,
            422,
            'Enter the consumer key, consumer secret and passkey to connect M-Pesa.',
        );

        $setting = $existing ?? new OrganizationMpesaSetting(['organization_id' => $organization->id]);

        $setting->fill([
            'environment' => $data['environment'],
            'shortcode' => $data['shortcode'],
            'shortcode_type' => $data['shortcode_type'],
            'status' => 'active',
            'verified_at' => null,
        ]);

        foreach ($secretFields as $field) {
            if (filled($data[$field] ?? null)) {
                $setting->{$field} = $data[$field];
            }
        }

        return $this->save($setting);
    }
}
