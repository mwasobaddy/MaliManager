<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_additional_charge_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 64);
            $table->decimal('previous_reading', 14, 2)->default(0);
            $table->decimal('current_reading', 14, 2)->default(0);
            $table->decimal('consumption', 14, 2)->default(0);
            $table->decimal('rate', 14, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('KES');
            $table->date('read_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['lease_id', 'name', 'read_on']);
            $table->index(['organization_id', 'read_on']);
            $table->index(['unit_id', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
    }
};
