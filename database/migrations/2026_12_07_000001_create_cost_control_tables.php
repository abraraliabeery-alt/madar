<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cost control for contracting projects (new tables and nullable columns only):
 *  - boq_item_budgets: estimated cost of each BOQ line by cost family
 *  - project_cost_entries: direct project costs and allocations of costs to BOQ lines
 *  - branches / cost_centers: where an accounting entry belongs (project, department, branch)
 *  - revenue_recognitions: percentage-of-completion snapshots and their postings
 *  - boq_item_id on purchase order lines and subcontracts, cost_center_id on accounting entries
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boq_item_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->foreignId('boq_item_id')->unique()->constrained('boq_items')->cascadeOnDelete();
            $table->decimal('materials', 14, 2)->default(0);
            $table->decimal('labour', 14, 2)->default(0);
            $table->decimal('equipment', 14, 2)->default(0);
            $table->decimal('subcontract', 14, 2)->default(0);
            $table->decimal('other', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('code', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });
        Schema::create('branch_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->timestamps();
            $table->unique(['branch_id', 'locale']);
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();   // a project's own cost centre
            $table->string('code', 20);
            $table->string('type', 20)->default('department');               // project | department
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });
        Schema::create('cost_center_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->constrained('cost_centers')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->timestamps();
            $table->unique(['cost_center_id', 'locale']);
        });

        Schema::create('project_cost_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('boq_item_id')->nullable()->index();
            $table->string('cost_type', 20);                                  // materials | labour | equipment | subcontract | other
            // direct = a new cost of the project; allocation = assigns part of an already-counted cost to a BOQ line
            $table->string('kind', 20)->default('direct');
            $table->date('entry_date');
            $table->decimal('quantity', 14, 3)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('paid_from', 10)->nullable();                     // account code credited when posted (1100, 1200, 2100)
            $table->string('source_type', 40)->nullable();                   // filled when another module records the cost
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });
        Schema::create('project_cost_entry_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_cost_entry_id')->constrained('project_cost_entries')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('description', 500);
            $table->timestamps();
            $table->unique(['project_cost_entry_id', 'locale'], 'pce_translations_unique');
        });

        Schema::create('revenue_recognitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->date('as_of_date');
            $table->string('method', 10);                                     // cost | survey
            $table->decimal('contract_value', 14, 2);
            $table->decimal('estimated_cost', 14, 2);
            $table->decimal('cost_to_date', 14, 2);
            $table->decimal('percent', 7, 3);
            $table->decimal('earned_to_date', 14, 2);
            $table->decimal('billed_to_date', 14, 2);
            $table->decimal('position', 14, 2);                               // + under-billed (asset), − over-billed (liability)
            $table->decimal('loss_provision', 14, 2)->default(0);
            $table->string('status', 12)->default('posted');                  // posted | superseded
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('boq_item_id')->nullable()->index()->after('purchase_order_id');
        });
        Schema::table('subcontracts', function (Blueprint $table) {
            $table->unsignedBigInteger('boq_item_id')->nullable()->index()->after('product_id');
        });
        Schema::table('accounting_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('cost_center_id')->nullable()->index()->after('facility_id');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_entries', fn (Blueprint $t) => $t->dropColumn('cost_center_id'));
        Schema::table('subcontracts', fn (Blueprint $t) => $t->dropColumn('boq_item_id'));
        Schema::table('purchase_order_items', fn (Blueprint $t) => $t->dropColumn('boq_item_id'));
        Schema::dropIfExists('revenue_recognitions');
        Schema::dropIfExists('project_cost_entry_translations');
        Schema::dropIfExists('project_cost_entries');
        Schema::dropIfExists('cost_center_translations');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('branch_translations');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('boq_item_budgets');
    }
};
