<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Conversion rate of one unit of a foreign currency to KES, used by the
 * reconciliation summary to show a KES-equivalent beside per-currency
 * buckets. KES itself is 1:1 by fallback, so no KES row is needed.
 */
class FxRate extends Model
{
    protected $primaryKey = 'currency';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'currency',
        'rate_to_kes',
    ];

    protected function casts(): array
    {
        return [
            'rate_to_kes' => 'decimal:6',
        ];
    }
}
