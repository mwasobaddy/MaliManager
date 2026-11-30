<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Per-currency conversion rates to KES for the reconciliation summary.
// KES itself is 1:1 by fallback when no row exists, so this table only
// needs rows for foreign currencies the organization actually receives.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fx_rates', function (Blueprint $table) {
            $table->string('currency', 3)->primary();
            $table->decimal('rate_to_kes', 18, 6);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_rates');
    }
};
