<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agreement_templates', function (Blueprint $table) {
            // Templates are written in one language; the tenant portal
            // shows the language that was chosen for that lease.
            $table->string('language', 5)->default('en')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('agreement_templates', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
};
