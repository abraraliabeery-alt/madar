<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee advances (سلف): a loan to the employee, repaid by automatic
 * monthly deductions from payroll until the remaining balance reaches zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_advances')) {
            return;
        }
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedBigInteger('facility_id')->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('monthly_deduction', 12, 2);
            $table->decimal('remaining', 12, 2);
            $table->string('status', 20)->default('active');   // active | settled | cancelled
            $table->string('reason', 500)->nullable();
            $table->date('granted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advances');
    }
};
