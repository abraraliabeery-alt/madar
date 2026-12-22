<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contracting core: bill of quantities, variation orders, subcontracts,
 * interim payment certificates (with retention) and the project schedule.
 * Translatable text (descriptions, titles, names) lives in *_translations
 * tables, following the app's base-table + translations-table pattern.
 * "project" = a top-level products row (products.parent_id IS NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Variation orders (أوامر التغيير)
        Schema::create('variation_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->unsignedInteger('number');
            $table->string('status', 20)->default('draft');          // draft | approved | rejected
            $table->decimal('amount', 14, 2)->default(0);            // sum of its BOQ lines (can be negative = omission)
            $table->unsignedSmallInteger('time_impact_days')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('variation_order_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variation_order_id')->constrained('variation_orders')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('title');
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['variation_order_id', 'locale']);
        });

        // ---- Bill of quantities (جدول الكميات)
        Schema::create('boq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('variation_order_id')->nullable()->index(); // line added by a variation order
            $table->string('code', 30)->nullable();                  // e.g. 2.1.3
            $table->string('unit', 20)->default('m3');               // m3 | m2 | m | ton | kg | no | ls | day
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('unit_rate', 14, 2)->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('boq_item_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boq_item_id')->constrained('boq_items')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('description', 500);
            $table->timestamps();
            $table->unique(['boq_item_id', 'locale']);
        });

        // ---- Subcontracts (مقاولو الباطن)
        Schema::create('subcontracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('subcontractor_facility_id')->nullable()->index(); // when the sub is on the platform
            $table->string('phone', 30)->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->decimal('retention_rate', 5, 2)->default(10);    // %
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');         // active | completed | terminated
            $table->timestamps();
        });
        Schema::create('subcontract_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcontract_id')->constrained('subcontracts')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('subcontractor_name');
            $table->string('scope');                                  // e.g. electrical works
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['subcontract_id', 'locale']);
        });

        // ---- Interim payment certificates (المستخلصات) — to the client or from a subcontractor
        Schema::create('payment_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('party', 20)->default('client');           // client | subcontractor
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->unsignedBigInteger('subcontract_id')->nullable()->index();
            $table->string('kind', 20)->default('progress');          // progress | retention_release
            $table->unsignedInteger('number');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('cumulative_percent', 5, 2)->nullable();  // subcontractor certificates by % complete
            $table->decimal('gross_to_date', 14, 2)->default(0);      // cumulative work done
            $table->decimal('previous_gross', 14, 2)->default(0);
            $table->decimal('gross_this', 14, 2)->default(0);         // this period
            $table->decimal('retention_rate', 5, 2)->default(0);
            $table->decimal('retention_amount', 14, 2)->default(0);   // held back this period
            $table->decimal('net_amount', 14, 2)->default(0);         // payable before VAT
            $table->string('status', 20)->default('draft');           // draft | approved
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('payment_certificate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_certificate_id')->constrained('payment_certificates')->cascadeOnDelete();
            $table->foreignId('boq_item_id')->constrained('boq_items')->cascadeOnDelete();
            $table->decimal('previous_qty', 14, 3)->default(0);
            $table->decimal('cumulative_qty', 14, 3)->default(0);
            $table->decimal('this_qty', 14, 3)->default(0);
            $table->decimal('unit_rate', 14, 2)->default(0);
            $table->decimal('amount_this', 14, 2)->default(0);
            $table->timestamps();
        });

        // ---- Project schedule (الجدول الزمني)
        Schema::create('project_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);      // actual % complete
            $table->unsignedSmallInteger('weight')->default(1);       // share of the whole project
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('project_phase_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_phase_id')->constrained('project_phases')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->timestamps();
            $table->unique(['project_phase_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_phase_translations');
        Schema::dropIfExists('project_phases');
        Schema::dropIfExists('payment_certificate_items');
        Schema::dropIfExists('payment_certificates');
        Schema::dropIfExists('subcontract_translations');
        Schema::dropIfExists('subcontracts');
        Schema::dropIfExists('boq_item_translations');
        Schema::dropIfExists('boq_items');
        Schema::dropIfExists('variation_order_translations');
        Schema::dropIfExists('variation_orders');
    }
};
