<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-organization Daraja credentials for rent STK. Secrets are encrypted
 * at rest; the shortcode and environment are safe to display.
 */
class OrganizationMpesaSetting extends Model
{
    protected $fillable = [
        'organization_id',
        'environment',
        'shortcode',
        'shortcode_type',
        'consumer_key',
        'consumer_secret',
        'passkey',
        'status',
        'verified_at',
        'c2b_registered_at',
        'c2b_registration_status',
        'c2b_registration_message',
        'c2b_confirmation_url',
        'c2b_validation_url',
    ];

    protected function casts(): array
    {
        return [
            'consumer_key' => 'encrypted',
            'consumer_secret' => 'encrypted',
            'passkey' => 'encrypted',
            'verified_at' => 'datetime',
            'c2b_registered_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function c2bRegistered(): bool
    {
        return $this->c2b_registration_status === 'registered' && $this->c2b_registered_at !== null;
    }

    public function isConfigured(): bool
    {
        return $this->status === 'active'
            && filled($this->shortcode)
            && filled($this->consumer_key)
            && filled($this->consumer_secret)
            && filled($this->passkey);
    }
}
