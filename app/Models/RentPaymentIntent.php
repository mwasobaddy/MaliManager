<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tenant-initiated M-Pesa STK attempt for rent. The callback lands by
 * CheckoutRequestID and creates the real Payment only once; retries resolve
 * to the same intent.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lease_id
 * @property int|null $occupant_id
 * @property int|null $user_id
 * @property int|null $payment_id
 * @property string $amount
 * @property string $currency
 * @property string $phone
 * @property string $status
 * @property string|null $checkout_request_id
 * @property string|null $mpesa_receipt
 */
class RentPaymentIntent extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'organization_id',
        'lease_id',
        'occupant_id',
        'user_id',
        'payment_id',
        'amount',
        'currency',
        'phone',
        'status',
        'merchant_request_id',
        'checkout_request_id',
        'mpesa_receipt',
        'result_code',
        'result_description',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function occupant(): BelongsTo
    {
        return $this->belongsTo(Occupant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }
}
