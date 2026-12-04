<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_service_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meter_service_id')->constrained()->cascadeOnDelete();
            $table->string('unit_of_measure', 24)->nullable();
            $table->decimal('default_rate', 14, 2)->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'meter_service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_service_overrides');
    }
};
