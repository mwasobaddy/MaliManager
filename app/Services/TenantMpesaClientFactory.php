<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use Botnetdobbs\Mpesa\Contracts\Client;

class TenantMpesaClientFactory
{
    public function for(Organization $organization): Client
    {
        $setting = $organization->mpesaSetting;

        abort_unless($setting !== null && $setting->isConfigured(), 422, 'M-Pesa is not configured for this organization.');

        return new TenantMpesaClient($setting);
    }
}
