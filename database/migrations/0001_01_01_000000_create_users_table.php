<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // The person_id foreign key is added in create_persons_table,
            // because persons does not exist yet at this point.
            $table->foreignId('person_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            // How this user wants to be notified (billing reminders, rent
            // reminders): email or sms. Chosen during onboarding, editable
            // in profile settings. Email is the default until SMS lands.
            $table->string('notification_channel')->default('email');
            // Per-event channel overrides (rent_reminder, billing_reminder,
            // weekly_digest, board_pack, operational_notice): auto follows
            // notification_channel, otherwise the stored mail|sms wins.
            $table->json('notification_preferences')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->string('status')->default('active');
            $table->string('provider')->nullable();
            $table->string('provider_id')->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->fullText(['name', 'email', 'phone'], 'users_fulltext_search');
            });
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropFullText('users_fulltext_search');
            });
        }

        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
