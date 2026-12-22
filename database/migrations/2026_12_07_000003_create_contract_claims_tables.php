<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contracts (group 3): claims and extensions of time, delay penalties, retention release
 * schedule, guarantees received from subcontractors, and the logic of the schedule
 * (dependencies between phases + the BOQ lines each phase covers). New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tr = function (string $name, string $fk, string $parent, callable $cols) {
            Schema::create($name, function (Blueprint $table) use ($fk, $parent, $cols, $name) {
                $table->id();
                $table->unsignedBigInteger($fk);
                $table->string('locale', 10);
                $cols($table);
                $table->timestamps();
                $table->unique([$fk, 'locale'], substr($name, 0, 50) . '_uq');
                $table->foreign($fk, substr($name, 0, 55) . '_fk')->references('id')->on($parent)->cascadeOnDelete();
            });
        };

        Schema::create('contract_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('subcontract_id')->nullable()->index();
            $table->string('party', 20);                 // client (we claim from the client) | subcontractor (claims against us)
            $table->unsignedInteger('number');
            $table->string('type', 10);                  // time | cost | both
            $table->date('event_date')->nullable();
            $table->date('submitted_date')->nullable();
            $table->unsignedInteger('claimed_days')->default(0);
            $table->decimal('claimed_amount', 14, 2)->default(0);
            $table->unsignedInteger('approved_days')->default(0);
            $table->decimal('approved_amount', 14, 2)->default(0);
            $table->string('status', 20)->default('draft');   // draft | submitted | approved | partial | rejected | withdrawn
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->unsignedBigInteger('variation_order_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        $tr('contract_claim_translations', 'contract_claim_id', 'contract_claims', function (Blueprint $t) {
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('basis', 500)->nullable();          // contract clause / reason
            $t->text('decision_notes')->nullable();
        });

        Schema::create('delay_terms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('party', 20);                 // client (imposed on us) | subcontractor (we impose)
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->unsignedBigInteger('subcontract_id')->nullable();
            $table->date('completion_date');
            $table->date('actual_completion_date')->nullable();
            $table->string('rate_type', 20)->default('percent');   // percent (of base per day) | amount (per day)
            $table->decimal('rate', 12, 4);
            $table->decimal('cap_percent', 6, 2)->default(10);
            $table->decimal('base_amount', 14, 2);
            $table->timestamps();
        });

        Schema::create('delay_penalties', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('delay_term_id')->index();
            $table->date('as_of_date');
            $table->unsignedInteger('delay_days');
            $table->decimal('amount_to_date', 14, 2);
            $table->decimal('amount', 14, 2);            // posted by this run (to date − earlier runs)
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('retention_release_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('party', 20);                 // client | subcontractor
            $table->unsignedBigInteger('subcontract_id')->nullable();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->string('milestone', 30);             // provisional_handover | final_handover | custom
            $table->decimal('percent', 6, 2);
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('planned');   // planned | released
            $table->unsignedBigInteger('payment_certificate_id')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subcontract_guarantees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->unsignedBigInteger('subcontract_id')->index();
            $table->string('type', 30);                  // performance | advance_payment | retention | warranty | other
            $table->string('bank_name', 150)->nullable();
            $table->string('guarantee_number', 80)->nullable();
            $table->decimal('amount', 14, 2);
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('status', 20)->default('held');      // held | returned | claimed
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        $tr('subcontract_guarantee_translations', 'subcontract_guarantee_id', 'subcontract_guarantees', fn (Blueprint $t) => $t->string('notes', 500)->nullable());

        Schema::create('phase_dependencies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('phase_id')->index();
            $table->unsignedBigInteger('predecessor_id')->index();
            $table->string('type', 2)->default('FS');    // FS finish-to-start | SS start-to-start
            $table->integer('lag_days')->default(0);
            $table->timestamps();
            $table->unique(['phase_id', 'predecessor_id']);
        });

        Schema::create('phase_boq_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('phase_id')->index();
            $table->unsignedBigInteger('boq_item_id')->index();
            $table->timestamps();
            $table->unique(['phase_id', 'boq_item_id']);
        });
    }

    public function down(): void
    {
        foreach (['phase_boq_items', 'phase_dependencies', 'subcontract_guarantee_translations', 'subcontract_guarantees', 'retention_release_plans',
            'delay_penalties', 'delay_terms', 'contract_claim_translations', 'contract_claims'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
