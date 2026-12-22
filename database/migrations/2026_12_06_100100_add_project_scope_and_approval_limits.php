<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Large-company controls, all additive (no existing data changes):
 *  - roles.project_scope: "all" (default, as before) or "assigned" = members of the
 *    role only see the projects they are on (product_user_relations, type project_member).
 *  - approval_limits: per job role and document type, the most a member may approve alone.
 *    Above it, the action becomes an approval request that climbs to whoever's limit covers it.
 *  - approvals: amount, facility, the stored action and each step of the chain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('roles', 'project_scope')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->string('project_scope', 20)->default('all')->after('facility_id');
            });
        }

        if (!Schema::hasTable('approval_limits')) {
            Schema::create('approval_limits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('facility_id');
                $table->unsignedBigInteger('role_id');
                $table->string('document_type', 40);
                $table->decimal('max_amount', 15, 2);
                $table->timestamps();
                $table->unique(['role_id', 'document_type']);
                $table->index('facility_id');
            });
        }

        Schema::table('approvals', function (Blueprint $table) {
            if (!Schema::hasColumn('approvals', 'facility_id')) {
                $table->unsignedBigInteger('facility_id')->nullable()->after('id');
                $table->index(['facility_id', 'status']);
            }
            if (!Schema::hasColumn('approvals', 'amount')) {
                $table->decimal('amount', 15, 2)->nullable()->after('type');
            }
            if (!Schema::hasColumn('approvals', 'payload')) {
                $table->json('payload')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('approvals', 'steps')) {
                $table->json('steps')->nullable()->after('payload');
            }
        });

        Schema::table('product_user_relations', function (Blueprint $table) {
            $table->index(['product_id', 'relation_type'], 'pur_product_type_idx');
            $table->index(['user_id', 'relation_type'], 'pur_user_type_idx');
        });
    }

    public function down(): void
    {
        Schema::table('product_user_relations', function (Blueprint $table) {
            $table->dropIndex('pur_product_type_idx');
            $table->dropIndex('pur_user_type_idx');
        });
        Schema::table('approvals', function (Blueprint $table) {
            $table->dropIndex(['facility_id', 'status']);
            $table->dropColumn(['facility_id', 'amount', 'payload', 'steps']);
        });
        Schema::dropIfExists('approval_limits');
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('project_scope');
        });
    }
};
