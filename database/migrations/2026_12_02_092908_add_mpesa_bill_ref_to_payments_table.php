<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // The paybill account number the payer typed. C2B matching uses
            // it before falling back to the sender's phone.
            $table->string('mpesa_bill_ref')->nullable()->after('mpesa_receipt');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('mpesa_bill_ref');
        });
    }
};
