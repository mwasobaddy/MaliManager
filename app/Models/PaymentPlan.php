<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An owner-created schedule for a lease's outstanding balance. It is a
 * payment view, not the arrears source of truth: RentArrearsService still
 * decides what is owed; the plan tracks how the balance is being cleared.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lease_id
 * @property int|null $created_by
 * @property string $total_amount
 * @property string $currency
 * @property int $installments_count
 * @property Carbon $starts_on
 * @property string $status
 * @property string|null $note
 */
class PaymentPlan extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'lease_id',
        'created_by',
        'total_amount',
        'currency',
        'installments_count',
        'starts_on',
        'status',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'installments_count' => 'integer',
            'starts_on' => 'date',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(PaymentPlanInstallment::class)->orderBy('sequence');
    }

    public function paidTotal(): string
    {
        $total = '0.00';

        foreach ($this->installments as $installment) {
            $total = bcadd($total, (string) $installment->paid_amount, 2);
        }

        return $total;
    }

    public function remainingTotal(): string
    {
        return bcsub((string) $this->total_amount, $this->paidTotal(), 2);
    }

    public function nextInstallment(): ?PaymentPlanInstallment
    {
        return $this->installments
            ->first(fn (PaymentPlanInstallment $installment): bool => $installment->status !== PaymentPlanInstallment::STATUS_PAID);
    }
}
