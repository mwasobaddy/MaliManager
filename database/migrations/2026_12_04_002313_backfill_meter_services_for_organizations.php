<?php

use App\Models\MeterService;
use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Organization::query()->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                MeterService::seedDefaults($organization);
            }
        });
    }

    public function down(): void
    {
        // Data backfill — nothing to reverse.
    }
};
