<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Monthly cost templates that generate their expense rows automatically:
// caretaker salary, garbage collection, water. Creating the template is
// the authorization, so generated rows land approved, never pending.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            // Same targeting as an expense: a property or land parcel,
            // optionally one unit inside that property.
            $table->nullableMorphs('expenseable');
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();

            $table->string('name');
            $table->string('category');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('KES');
            $table->text('notes')->nullable();

            // Day of month the row posts. Months without the day post on
            // the last day instead — February still pays the salary.
            $table->unsignedTinyInteger('day_of_month')->default(1);
            $table->boolean('is_active')->default(true);
            $table->date('last_generated_on')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');
    }
};
