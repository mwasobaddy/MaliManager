<?php

declare(strict_types=1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationMpesaSetting;
use App\Services\Service;
use App\Services\TenantMpesaClientFactory;
use Illuminate\Support\Facades\Log;

/**
 * Point the landlord's Daraja shortcode at this organization's tenant
 * domain. Registration failures are recorded on the setting instead of
 * rolling back the credentials the owner just saved.
 */
class RegisterC2bUrls extends Service
{
    /**
     * @return array{ok: bool, message: string}
     */
    public function handle(Organization $organization): array
    {
        $setting = $organization->mpesaSetting;

        if ($setting === null || ! $setting->isConfigured()) {
            return ['ok' => false, 'message' => 'Save your Daraja credentials first.'];
        }

        $domain = $organization->tenant?->domains()->first()?->domain;

        if ($domain === null) {
            return $this->recordFailure($setting, 'The organization has no tenant domain yet.');
        }

        $scheme = app()->environment('production') ? 'https' : 'http';
        $confirmation = "{$scheme}://{$domain}/payments/c2b/confirm";
        $validation = "{$scheme}://{$domain}/payments/c2b/validate";

        $setting->fill([
            'c2b_confirmation_url' => $confirmation,
            'c2b_validation_url' => $validation,
        ])->save();

        try {
            $response = app(TenantMpesaClientFactory::class)
                ->for($organization)
                ->c2bRegister([
                    'ShortCode' => (string) $setting->shortcode,
                    'ResponseType' => 'Completed',
                    'ConfirmationURL' => $confirmation,
                    'ValidationURL' => $validation,
                ]);

            if (! $response->isSuccessful()) {
                return $this->recordFailure(
                    $setting,
                    $response->getResponseDescription() ?: 'Daraja rejected the C2B registration.',
                );
            }

            $setting->fill([
                'c2b_registered_at' => now(),
                'c2b_registration_status' => 'registered',
                'c2b_registration_message' => $response->getResponseDescription() ?: 'C2B URLs registered.',
            ])->save();

            return ['ok' => true, 'message' => $response->getResponseDescription() ?: 'C2B URLs registered.'];
        } catch (\Throwable $exception) {
            Log::warning('C2B URL registration failed.', [
                'organization_id' => $organization->id,
                'error' => $exception->getMessage(),
            ]);

            return $this->recordFailure($setting, $exception->getMessage());
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function recordFailure(OrganizationMpesaSetting $setting, string $message): array
    {
        $setting->fill([
            'c2b_registered_at' => null,
            'c2b_registration_status' => 'failed',
            'c2b_registration_message' => $message,
        ])->save();

        return ['ok' => false, 'message' => $message];
    }
}
