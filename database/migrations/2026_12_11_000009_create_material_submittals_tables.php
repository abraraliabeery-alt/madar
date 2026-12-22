<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Material submittals (طلبات اعتماد المواد): the contractor submits a material for the consultant's /
 * engineer's approval, each resubmission is a new revision with its own files and review result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_submittals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();     // the project
            $table->foreignId('boq_item_id')->nullable()->constrained('boq_items')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('number', 40);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('manufacturer')->nullable();
            $table->string('spec_section', 100)->nullable();
            // draft | submitted | approved | approved_as_noted | rejected | revise_resubmit
            $table->string('status', 30)->default('draft');
            $table->unsignedSmallInteger('current_revision')->default(0);
            $table->date('due_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'product_id', 'status']);
        });

        Schema::create('material_submittal_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_submittal_id')->constrained('material_submittals')->cascadeOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->string('status', 30)->default('draft');
            $table->text('note')->nullable();          // what the submitter says about this revision
            $table->text('review_note')->nullable();   // the reviewer's comments
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['material_submittal_id', 'revision'], 'ms_rev_unique');
        });

        Schema::create('material_submittal_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_submittal_revision_id')->constrained('material_submittal_revisions')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_submittal_files');
        Schema::dropIfExists('material_submittal_revisions');
        Schema::dropIfExists('material_submittals');
    }
};
