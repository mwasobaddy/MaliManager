<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A monthly cost template: the same expense posted every month without
 * re-entry. Generation stamps one approved row per calendar month;
 * pausing the template stops future rows without touching history.
 */
class RecurringExpense extends Model
{
    /** @use HasFactory<RecurringExpenseFactory> */
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'expenseable_type',
        'expenseable_id',
        'unit_id',
        'name',
        'category',
        'amount',
        'currency',
        'notes',
        'day_of_month',
        'is_active',
        'last_generated_on',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_active' => 'boolean',
            'last_generated_on' => 'date',
            'day_of_month' => 'integer',
        ];
    }

    public function expenseable(): MorphTo
    {
        return $this->morphTo();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
