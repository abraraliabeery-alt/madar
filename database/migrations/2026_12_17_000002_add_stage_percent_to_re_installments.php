<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stage payment of an off-plan sale falls due when the project's certified completion reaches this percent
 * (null = an ordinary dated instalment). due_date stays the expected date until the stage is certified.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('re_installments', function (Blueprint $table) {
            $table->decimal('due_at_percent', 5, 2)->nullable()->after('due_date');
            $table->date('stage_reached_at')->nullable()->after('due_at_percent');
        });
    }

    public function down(): void
    {
        Schema::table('re_installments', function (Blueprint $table) {
            $table->dropColumn(['due_at_percent', 'stage_reached_at']);
        });
    }
};
