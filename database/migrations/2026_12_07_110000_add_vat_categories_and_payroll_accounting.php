<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT category per invoice / contract (standard, zero-rated, exempt, out of scope);
 * GOSI shares on payroll lines; end-of-service accruals and settlements; intercompany accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('tax_category', 20)->default('standard')->after('tax_amount');
        });
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('tax_category', 20)->nullable();
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->decimal('gosi_employee', 12, 2)->default(0);
            $table->decimal('gosi_employer', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->unsignedBigInteger('cost_center_id')->nullable();
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('journal_entry_id')->nullable();
        });
        Schema::table('employee_advances', function (Blueprint $table) {
            $table->unsignedBigInteger('journal_entry_id')->nullable();
        });

        Schema::create('eos_accruals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('period', 7);
            $table->decimal('years_of_service', 8, 2)->default(0);
            $table->decimal('required', 14, 2);          // liability at month end (full entitlement)
            $table->decimal('amount', 14, 2);            // charge of the month (can be negative)
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'period']);
        });
        Schema::create('eos_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('settlement_date');
            $table->string('reason', 30);
            $table->decimal('years_of_service', 8, 2);
            $table->decimal('entitlement', 14, 2);
            $table->decimal('provision_used', 14, 2);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->boolean('is_intercompany')->default(false);
            $table->unsignedBigInteger('counterparty_facility_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chart_of_accounts', fn (Blueprint $t) => $t->dropColumn(['is_intercompany', 'counterparty_facility_id']));
        Schema::dropIfExists('eos_settlements');
        Schema::dropIfExists('eos_accruals');
        Schema::table('employee_advances', fn (Blueprint $t) => $t->dropColumn('journal_entry_id'));
        Schema::table('payroll_runs', fn (Blueprint $t) => $t->dropColumn('journal_entry_id'));
        Schema::table('payroll_items', fn (Blueprint $t) => $t->dropColumn(['gosi_employee', 'gosi_employer', 'advance_deduction', 'cost_center_id']));
        Schema::table('contracts', fn (Blueprint $t) => $t->dropColumn('tax_category'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('tax_category'));
    }
};
