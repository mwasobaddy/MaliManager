<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable()->index();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained()->nullOnDelete();

            // The renter record when raised by an occupant.
            $table->foreignId('occupant_id')->nullable()->constrained()->nullOnDelete();

            // The user who raised it (occupant or staff).
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();

            // Staff member assigned to handle the request.
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            $table->string('title');
            $table->text('description');

            $table->string('status')->default('opened')->index();
            $table->string('priority')->default('medium');
            $table->string('ai_priority')->nullable();
            // AI triage reason, shown beside the suggestion ("broken pipe").
            $table->text('ai_reason')->nullable();

            // SLA timers: resolve deadline from the priority policy at log
            // time; first staff response (assign or status move); escalation
            // level (0 = on track, 1 = assignee nudged, 2 = owners nudged).
            // acknowledged_at clears the breach flag without resolving.
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();

            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
            $table->index(['property_id', 'status']);

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $table->fullText(['title', 'description', 'status', 'priority', 'ai_priority'], 'maintenance_requests_fulltext_search');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_requests');
    }
};
