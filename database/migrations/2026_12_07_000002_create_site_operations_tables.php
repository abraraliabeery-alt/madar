<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site operations (new tables and nullable columns only):
 *  - equipment, its usage logs (hours charged to projects) and maintenance
 *  - daily site reports: weather, own staff / hired labour / subcontractor manpower, equipment hours,
 *    work done per BOQ line, obstacles — hired labour and equipment become project cost on approval
 *  - petty cash funds (العهد النقدية) and their top-ups, expenses and returns
 *  - quality & safety: incidents, checklists (templates + inspections), non-conformance reports
 *  - warehouses and stock counts; warehouse_id / unit_cost / reason on inventory movements
 */
return new class extends Migration
{
    public function up(): void
    {
        $tr = function (string $name, string $fk, string $parent, callable $cols) {
            Schema::create($name, function (Blueprint $table) use ($fk, $parent, $cols, $name) {
                $table->id();
                $table->unsignedBigInteger($fk);
                $table->foreign($fk, substr($name, 0, 55) . '_fk')->references('id')->on($parent)->cascadeOnDelete();
                $table->string('locale', 10)->index();
                $cols($table);
                $table->timestamps();
                $table->unique([$fk, 'locale'], $name . '_unique');
            });
        };

        // ------------------------------------------------------------ equipment
        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('category', 30)->default('other');
            $table->string('plate_number', 40)->nullable();
            $table->string('ownership', 10)->default('owned');           // owned | rented
            $table->decimal('hourly_rate', 12, 2)->default(0);           // charged to projects per working hour
            $table->string('status', 20)->default('available');          // available | in_use | maintenance | out_of_service
            $table->unsignedBigInteger('current_product_id')->nullable()->index();
            $table->decimal('meter_hours', 12, 1)->default(0);
            $table->unsignedInteger('service_interval_hours')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 14, 2)->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });
        $tr('equipment_translations', 'equipment_id', 'equipment', fn (Blueprint $t) => $t->string('name'));

        Schema::create('equipment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('boq_item_id')->nullable()->index();
            $table->unsignedBigInteger('daily_report_id')->nullable()->index();
            $table->date('log_date');
            $table->decimal('hours', 8, 2);
            $table->decimal('idle_hours', 8, 2)->default(0);
            $table->decimal('fuel_litres', 10, 2)->nullable();
            $table->decimal('rate', 12, 2);
            $table->decimal('cost', 14, 2);
            $table->unsignedBigInteger('operator_employee_id')->nullable();
            $table->unsignedBigInteger('project_cost_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->string('type', 20)->default('preventive');           // preventive | repair | inspection
            $table->date('maintenance_date');
            $table->decimal('meter_hours', 12, 1)->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->string('paid_from', 10)->nullable();                 // 1100 | 1200 | 2100 | null = not posted
            $table->date('next_due_date')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        $tr('equipment_maintenance_translations', 'equipment_maintenance_id', 'equipment_maintenances', fn (Blueprint $t) => $t->string('description', 500));

        // ------------------------------------------------------------ daily site report
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->date('report_date');
            $table->string('weather', 20)->nullable();                   // clear | cloudy | hot | rain | wind | dust
            $table->decimal('temperature', 4, 1)->nullable();
            $table->decimal('work_hours', 4, 1)->nullable();
            $table->boolean('work_stopped')->default(false);
            $table->string('status', 12)->default('draft');              // draft | submitted | approved
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'report_date']);
        });
        $tr('daily_report_translations', 'daily_report_id', 'daily_reports', function (Blueprint $t) {
            $t->text('work_done')->nullable();
            $t->text('obstacles')->nullable();
            $t->text('notes')->nullable();
        });
        // Manpower: hired labour by trade (costed) or a subcontractor's crew (count only, paid through certificates)
        Schema::create('daily_report_labour', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_id')->constrained('daily_reports')->cascadeOnDelete();
            $table->string('trade', 30);
            $table->unsignedBigInteger('subcontract_id')->nullable();
            $table->unsignedBigInteger('boq_item_id')->nullable();
            $table->unsignedSmallInteger('workers');
            $table->decimal('hours', 6, 2)->default(8);
            $table->decimal('daily_rate', 10, 2)->default(0);           // per worker per day (0 for a subcontractor crew)
            $table->decimal('cost', 14, 2)->default(0);
            $table->unsignedBigInteger('project_cost_entry_id')->nullable();
            $table->timestamps();
        });
        // Quantities executed today per BOQ line
        Schema::create('daily_report_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_id')->constrained('daily_reports')->cascadeOnDelete();
            $table->unsignedBigInteger('boq_item_id')->index();
            $table->decimal('quantity', 14, 3);
            $table->timestamps();
        });

        // ------------------------------------------------------------ petty cash
        Schema::create('petty_cash_funds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('custodian_user_id')->index();
            $table->decimal('limit_amount', 14, 2)->default(0);
            $table->string('status', 10)->default('open');               // open | closed
            $table->timestamps();
        });
        $tr('petty_cash_fund_translations', 'petty_cash_fund_id', 'petty_cash_funds', fn (Blueprint $t) => $t->string('name'));
        Schema::create('petty_cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('petty_cash_fund_id')->constrained('petty_cash_funds')->cascadeOnDelete();
            $table->string('type', 10);                                  // top_up | expense | return
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);                            // before VAT for expenses
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->string('cost_type', 20)->nullable();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('boq_item_id')->nullable();
            $table->string('receipt_number', 60)->nullable();
            $table->string('supplier_name', 255)->nullable();
            $table->string('paid_from', 10)->nullable();                 // top-up source / return destination (1100, 1200)
            $table->string('status', 12)->default('approved');          // pending | approved | rejected (expenses wait for approval)
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('project_cost_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        $tr('petty_cash_transaction_translations', 'petty_cash_transaction_id', 'petty_cash_transactions', fn (Blueprint $t) => $t->string('description', 500));

        // ------------------------------------------------------------ quality & safety
        Schema::create('safety_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedInteger('number');
            $table->dateTime('occurred_at');
            $table->string('type', 30);                                  // near_miss | first_aid | medical | lost_time | property_damage | environmental | fatality
            $table->string('severity', 10)->default('low');              // low | medium | high | critical
            $table->unsignedSmallInteger('injured_count')->default(0);
            $table->unsignedSmallInteger('lost_days')->default(0);
            $table->string('status', 15)->default('open');               // open | investigating | closed
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('reported_by')->nullable();
            $table->timestamps();
        });
        $tr('safety_incident_translations', 'safety_incident_id', 'safety_incidents', function (Blueprint $t) {
            $t->string('title');
            $t->text('description')->nullable();
            $t->text('root_cause')->nullable();
            $t->text('corrective_action')->nullable();
        });

        Schema::create('inspection_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('kind', 10);                                  // quality | safety
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $tr('inspection_template_translations', 'inspection_template_id', 'inspection_templates', fn (Blueprint $t) => $t->string('name'));
        Schema::create('inspection_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_template_id')->constrained('inspection_templates')->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        $tr('inspection_template_item_translations', 'inspection_template_item_id', 'inspection_template_items', fn (Blueprint $t) => $t->string('text', 500));

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->foreignId('inspection_template_id')->constrained('inspection_templates')->cascadeOnDelete();
            $table->unsignedBigInteger('boq_item_id')->nullable();
            $table->date('inspection_date');
            $table->string('result', 10);                                // pass | fail
            $table->unsignedTinyInteger('score')->default(0);            // % of applicable items passed
            $table->unsignedBigInteger('inspector_id')->nullable();
            $table->timestamps();
        });
        $tr('inspection_translations', 'inspection_id', 'inspections', fn (Blueprint $t) => $t->text('notes')->nullable());
        Schema::create('inspection_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_template_item_id')->constrained('inspection_template_items')->cascadeOnDelete();
            $table->string('answer', 5);                                 // pass | fail | na
            $table->timestamps();
        });

        Schema::create('ncrs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedInteger('number');
            $table->unsignedBigInteger('inspection_id')->nullable();
            $table->unsignedBigInteger('boq_item_id')->nullable();
            $table->unsignedBigInteger('subcontract_id')->nullable();
            $table->date('raised_date');
            $table->date('due_date')->nullable();
            $table->string('severity', 10)->default('minor');            // minor | major
            $table->string('status', 15)->default('open');               // open | action_taken | closed
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('raised_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
        });
        $tr('ncr_translations', 'ncr_id', 'ncrs', function (Blueprint $t) {
            $t->string('title');
            $t->text('description')->nullable();
            $t->text('root_cause')->nullable();
            $t->text('corrective_action')->nullable();
        });

        // ------------------------------------------------------------ warehouses & stock counts
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('code', 20);
            $table->unsignedBigInteger('product_id')->nullable()->index();   // a site store belongs to a project
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });
        $tr('warehouse_translations', 'warehouse_id', 'warehouses', fn (Blueprint $t) => $t->string('name'));

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable()->index()->after('facility_id');   // null = main store
            $table->string('reason', 20)->nullable()->after('type');            // receipt | issue | transfer | count | return
            $table->decimal('unit_cost', 14, 4)->nullable()->after('quantity');
            $table->unsignedBigInteger('boq_item_id')->nullable()->after('product_id');
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id')->nullable();          // null = main store
            $table->date('count_date');
            $table->string('status', 10)->default('draft');              // draft | posted
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->string('description');
            $table->string('unit')->nullable();
            $table->decimal('system_qty', 14, 3);
            $table->decimal('counted_qty', 14, 3)->nullable();
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn(['warehouse_id', 'reason', 'unit_cost', 'boq_item_id']));
        foreach (['warehouse_translations', 'warehouses', 'ncr_translations', 'ncrs', 'inspection_answers', 'inspection_translations', 'inspections',
            'inspection_template_item_translations', 'inspection_template_items', 'inspection_template_translations', 'inspection_templates',
            'safety_incident_translations', 'safety_incidents', 'petty_cash_transaction_translations', 'petty_cash_transactions',
            'petty_cash_fund_translations', 'petty_cash_funds', 'daily_report_progress', 'daily_report_labour', 'daily_report_translations',
            'daily_reports', 'equipment_maintenance_translations', 'equipment_maintenances', 'equipment_logs', 'equipment_translations', 'equipment'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
