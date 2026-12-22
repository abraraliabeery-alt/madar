<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real-estate development on top of the products catalogue:
 *  - a development project is a Product (category system_key 're_development_project') and each unit a child Product
 *    (category 're_development_unit'); their descriptive data (building, floor, type, area, listed price, Wafi licence,
 *    consultant, escrow bank/IBAN...) are attributes of those categories, so a company can add its own fields;
 *  - the tables below hold only what the books need: the project's and unit's financial profile (keyed by product_id)
 *    and the money movements — capitalised costs, unit sales (IFRS 15), instalments, collections, Wafi escrow
 *    withdrawals, project loans (IAS 23) and the Real Estate Transaction Tax.
 * Everywhere product_id is the project's product and unit_product_id the unit's product.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Stable handle for categories the system itself relies on
        if (!Schema::hasColumn('categories', 'system_key')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->string('system_key', 60)->nullable()->unique()->after('platform_mode');
            });
        }

        Schema::create('re_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->unique();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->string('code', 30);
            $table->string('status', 20)->default('planning');               // planning | under_construction | completed
            $table->string('revenue_method', 20)->default('point_in_time');  // point_in_time | over_time (IFRS 15.35(c))
            $table->string('allocation_basis', 10)->default('area');          // area | value
            $table->decimal('completion_percent', 6, 2)->default(0);
            $table->decimal('estimated_total_cost', 16, 2)->default(0);
            $table->date('completed_at')->nullable();
            $table->decimal('transferred_to_finished', 16, 2)->default(0);
            $table->boolean('is_off_plan')->default(false);
            $table->string('escrow_account_code', 20)->nullable();
            $table->decimal('escrow_retention_percent', 5, 2)->default(10);
            $table->decimal('certified_percent', 6, 2)->default(0);           // consultant-certified progress
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });

        Schema::create('re_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();                // project
            $table->unsignedBigInteger('unit_product_id')->unique();          // unit
            $table->string('status', 20)->default('available');               // available | reserved | sold | handed_over
            $table->decimal('allocated_cost', 16, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('re_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('cost_type', 20);                                   // land | development | borrowing | other
            $table->decimal('amount', 16, 2);
            $table->date('entry_date');
            $table->string('description', 255)->nullable();
            $table->string('credit_account', 20)->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('re_sales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('unit_product_id')->index();
            $table->string('contract_number', 40);
            $table->unsignedBigInteger('buyer_user_id')->nullable()->index();  // the buyer's account on the platform, when known
            $table->string('buyer_name');                                       // as written on the contract
            $table->string('buyer_id_number', 30)->nullable();
            $table->string('buyer_phone', 30)->nullable();
            $table->boolean('buyer_is_citizen')->default(true);
            $table->boolean('first_home')->default(false);
            $table->date('sale_date');
            $table->decimal('price', 16, 2);
            $table->decimal('down_payment', 16, 2)->default(0);
            $table->string('status', 20)->default('reserved');                // reserved | contracted | handed_over | cancelled
            $table->string('revenue_method', 20)->default('point_in_time');
            $table->decimal('rett_rate', 5, 2)->default(5);
            $table->decimal('rett_exemption', 16, 2)->default(0);
            $table->decimal('rett_amount', 16, 2)->default(0);
            $table->string('rett_borne_by', 10)->default('buyer');            // buyer | seller
            $table->date('rett_paid_at')->nullable();
            $table->decimal('collected', 16, 2)->default(0);
            $table->decimal('revenue_recognized', 16, 2)->default(0);
            $table->decimal('cost_recognized', 16, 2)->default(0);
            $table->date('handed_over_at')->nullable();
            $table->date('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->decimal('refunded_amount', 16, 2)->default(0);
            $table->decimal('forfeited_amount', 16, 2)->default(0);  // kept by the developer under the contract
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'contract_number']);
        });

        Schema::create('re_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('re_sale_id')->constrained('re_sales')->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->date('due_date');
            $table->decimal('amount', 16, 2);
            $table->decimal('paid_amount', 16, 2)->default(0);
            $table->string('status', 20)->default('pending');                 // pending | partial | paid | cancelled
            $table->timestamps();
        });

        Schema::create('re_collections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->foreignId('re_sale_id')->constrained('re_sales')->cascadeOnDelete();
            $table->string('kind', 10)->default('price');                     // price | rett | refund (negative: money returned to the buyer)
            $table->date('collection_date');
            $table->decimal('amount', 16, 2);
            $table->string('account_code', 20);                               // escrow (off-plan) or bank
            $table->string('reference', 100)->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('re_escrow_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->date('withdrawal_date');
            $table->decimal('amount', 16, 2);
            $table->decimal('certified_percent', 6, 2);
            $table->string('certificate_number', 60);
            $table->string('consultant_name', 150)->nullable();
            $table->string('purpose', 255)->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('re_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->string('lender', 150);
            $table->string('reference', 60)->nullable();
            $table->string('loan_type', 20)->default('project_finance');
            $table->decimal('principal', 16, 2);
            $table->decimal('outstanding', 16, 2);
            $table->decimal('annual_rate', 6, 3);
            $table->date('start_date');
            $table->unsignedSmallInteger('term_months');
            $table->boolean('capitalise')->default(true);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('re_loan_accruals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('re_loan_id')->constrained('re_loans')->cascadeOnDelete();
            $table->string('period', 7);
            $table->decimal('interest', 16, 2);
            $table->boolean('capitalised')->default(false);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['re_loan_id', 'period']);
        });
        Schema::create('re_loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('re_loan_id')->constrained('re_loans')->cascadeOnDelete();
            $table->date('payment_date');
            $table->decimal('principal', 16, 2)->default(0);
            $table->decimal('interest', 16, 2)->default(0);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['re_loan_payments', 're_loan_accruals', 're_loans', 're_escrow_withdrawals', 're_collections', 're_installments', 're_sales', 're_costs', 're_units', 're_projects'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('categories', 'system_key')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropUnique(['system_key']);
                $table->dropColumn('system_key');
            });
        }
    }
};
