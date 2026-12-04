<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statement_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('currency', 3);
            $table->decimal('expected', 14, 2);
            $table->decimal('paid', 14, 2);
            $table->decimal('outstanding', 14, 2);
            $table->decimal('advance', 14, 2)->default(0);
            $table->json('payload');
            $table->timestamps();

            $table->unique(['lease_id', 'year', 'month']);
            $table->index(['organization_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_snapshots');
    }
};
