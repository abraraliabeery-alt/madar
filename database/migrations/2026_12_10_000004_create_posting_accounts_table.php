<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ربط الحسابات: per company, which account each automatic posting purpose uses
 * (purpose keys are listed in App\Support\PostingAccounts). No row = the default code.
 * Rows "cash_list:{id}" list the company's cash & bank accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('posting_accounts')) {
            Schema::create('posting_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
                $table->string('purpose', 60);
                $table->foreignId('account_id')->constrained('chart_of_accounts')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['facility_id', 'purpose']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('posting_accounts');
    }
};
