<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where an imported schedule phase came from (MS Project / Primavera ids, WBS, original link
 * types), so a re-import updates the same phases and an export gives the planner back their codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_schedule_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->foreignId('phase_id')->unique()->constrained('project_phases')->cascadeOnDelete();
            $table->string('source', 10);            // mspdi | xer | p6xml
            $table->string('external_key', 64);      // MSP UID / P6 task_id / ObjectId
            $table->string('external_code', 64)->nullable();   // WBS code / Activity ID
            $table->string('wbs', 500)->nullable();
            $table->boolean('milestone')->default(false);
            $table->json('link_types')->nullable();  // predecessor external key => FF|SF when not FS/SS
            $table->timestamps();
            $table->index(['product_id', 'source', 'external_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_schedule_links');
    }
};
