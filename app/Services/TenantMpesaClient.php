<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OrganizationMpesaSetting;
use Botnetdobbs\Mpesa\Contracts\Client;
use Botnetdobbs\Mpesa\Contracts\Response;
use Botnetdobbs\Mpesa\Data\Api\MpesaResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The small slice of Daraja we need for per-organization rent STK. The
 * package client reads one global passkey; a landlord's passkey belongs to
 * their shortcode, so this client builds the password from their own
 * encrypted credentials.
 */
class TenantMpesaClient implements Client
{
    public function __construct(private readonly OrganizationMpesaSetting $setting) {}

    public function stkPush(array $data): Response
    {
        $environment = $this->setting->environment;
        $baseUrl = rtrim((string) config("mpesa.endpoints.{$environment}.base_url"), '/');
        $endpoint = (string) config("mpesa.endpoints.{$environment}.stk_push");
        $timestamp = now()->format('YmdHis');
        $shortcode = (string) $this->setting->shortcode;

        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password' => base64_encode($shortcode.(string) $this->setting->passkey.$timestamp),
            'Timestamp' => $timestamp,
            'TransactionType' => $this->setting->shortcode_type === 'till'
                ? 'CustomerBuyGoodsOnline'
                : 'CustomerPayBillOnline',
            'Amount' => (int) $data['Amount'],
            'PartyA' => (string) $data['PhoneNumber'],
            'PartyB' => $shortcode,
            'PhoneNumber' => (string) $data['PhoneNumber'],
            'CallBackURL' => (string) $data['CallBackURL'],
            'AccountReference' => (string) $data['AccountReference'],
            'TransactionDesc' => (string) ($data['TransactionDesc'] ?? 'Rent'),
        ];

        $response = Http::withToken($this->token($baseUrl))
            ->acceptJson()
            ->timeout(60)
            ->post($baseUrl.$endpoint, $payload);

        return new MpesaResponse($response);
    }

    private function token(string $baseUrl): string
    {
        $key = 'mpesa_token_'.hash('sha256', $this->setting->consumer_key);

        return Cache::remember($key, now()->addMinutes(50), function () use ($baseUrl): string {
            $response = Http::withBasicAuth(
                (string) $this->setting->consumer_key,
                (string) $this->setting->consumer_secret,
            )->get($baseUrl.'/oauth/v1/generate', ['grant_type' => 'client_credentials']);

            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new \DomainException('M-Pesa credentials were rejected. Check the consumer key and secret.');
            }

            return $response->json('access_token');
        });
    }

    public function stkQuery(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function b2c(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function b2b(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function c2bRegister(array $data): Response
    {
        $environment = $this->setting->environment;
        $baseUrl = rtrim((string) config("mpesa.endpoints.{$environment}.base_url"), '/');
        $endpoint = (string) config("mpesa.endpoints.{$environment}.c2b_register");

        $response = Http::withToken($this->token($baseUrl))
            ->acceptJson()
            ->timeout(60)
            ->post($baseUrl.$endpoint, $data);

        return new MpesaResponse($response);
    }

    public function c2bSimulate(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function accountBalance(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function reversal(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }

    public function transactionStatus(array $data): Response
    {
        throw new \BadMethodCallException('Not used for rent payments.');
    }
}
