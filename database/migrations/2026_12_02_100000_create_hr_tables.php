<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR for contracting companies: employee file (contract, salary, iqama, work
 * permit, bank), daily attendance per project/site, and monthly payroll runs.
 * Translatable text (name, job title, notes) lives in employee_translations,
 * following the app's base-table + translations-table pattern.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable()->index();      // linked login, if any
            $table->unsignedBigInteger('product_id')->nullable()->index();   // current project / site
            $table->string('employee_number', 50)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('nationality', 2)->nullable();                    // ISO country code
            $table->string('id_type', 20)->default('iqama');                  // iqama | national_id
            $table->string('id_number', 30)->nullable();
            $table->date('id_expiry')->nullable();
            $table->string('work_permit_number', 30)->nullable();
            $table->date('work_permit_expiry')->nullable();
            $table->string('passport_number', 30)->nullable();
            $table->date('passport_expiry')->nullable();
            $table->date('hire_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->string('contract_type', 20)->default('limited');          // limited | unlimited
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('housing_allowance', 12, 2)->default(0);
            $table->decimal('transport_allowance', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->string('bank_name', 100)->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('status', 20)->default('active');                  // active | on_leave | terminated
            $table->date('termination_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->string('job_title')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'locale']);
        });

        Schema::create('employee_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();   // project/site worked on that day
            $table->date('date');
            $table->string('status', 20)->default('present');                // present | absent | leave | sick
            $table->decimal('hours', 5, 2)->nullable();
            $table->decimal('overtime_hours', 5, 2)->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('period', 7);                                      // YYYY-MM
            $table->string('status', 20)->default('draft');                   // draft | approved | paid
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'period']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->decimal('overtime', 12, 2)->default(0);
            $table->unsignedSmallInteger('absent_days')->default(0);
            $table->decimal('absence_deduction', 12, 2)->default(0);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employee_attendances');
        Schema::dropIfExists('employee_translations');
        Schema::dropIfExists('employees');
    }
};
