<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared project workspace (منصة المشروع المشتركة): the main contractor invites subcontractors, consultants and suppliers
 * (other companies on the platform) to a project. Each company keeps its own ledger and prices; the workspace carries
 * the shared work: subcontract and variation acceptance, payment certificates with documents, RFIs, correspondence,
 * shared documents with revisions, the schedule by company, and daily/safety reports from the subcontractors.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('host_facility_id')->index();
            $table->unsignedBigInteger('member_facility_id')->index();
            $table->string('role', 20)->default('subcontractor');        // subcontractor | consultant | supplier | client_rep
            $table->unsignedBigInteger('subcontract_id')->nullable();
            $table->json('scope')->nullable();                           // {"modules":[...], "phase_ids":[...]}
            $table->string('status', 12)->default('invited');            // invited | active | declined | removed
            $table->string('invite_email')->nullable();
            $table->text('message')->nullable();
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->unsignedBigInteger('responded_by')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'member_facility_id']);
        });

        Schema::table('subcontracts', function (Blueprint $table) {
            $table->string('acceptance_status', 12)->default('internal')->after('status'); // internal | pending | accepted | rejected
            $table->unsignedBigInteger('responded_by')->nullable()->after('acceptance_status');
            $table->timestamp('responded_at')->nullable()->after('responded_by');
            $table->string('response_note', 1000)->nullable()->after('responded_at');
        });
        Schema::table('variation_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('subcontract_id')->nullable()->index()->after('contract_id');
            $table->string('acceptance_status', 12)->nullable()->after('status');            // pending | accepted | rejected
            $table->unsignedBigInteger('responded_by')->nullable()->after('acceptance_status');
            $table->timestamp('responded_at')->nullable()->after('responded_by');
            $table->string('response_note', 1000)->nullable()->after('responded_at');
        });
        Schema::table('payment_certificates', function (Blueprint $table) {
            $table->unsignedBigInteger('submitted_by_facility_id')->nullable()->index()->after('created_by');
            $table->timestamp('submitted_at')->nullable()->after('submitted_by_facility_id');
            $table->string('review_status', 12)->nullable()->after('submitted_at');           // submitted | returned | approved
            $table->string('review_note', 1000)->nullable()->after('review_status');
            $table->unsignedBigInteger('reviewed_by')->nullable()->after('review_note');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('reviewed_by');
            $table->unsignedBigInteger('counterpart_journal_id')->nullable()->after('journal_entry_id');
            $table->unsignedBigInteger('counterpart_invoice_id')->nullable()->after('counterpart_journal_id');
        });
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('counterpart_facility_id')->nullable()->after('reversed_by_id');
            $table->unsignedBigInteger('counterpart_journal_id')->nullable()->after('counterpart_facility_id');
        });
        Schema::table('project_phases', function (Blueprint $table) {
            $table->unsignedBigInteger('assigned_facility_id')->nullable()->index()->after('product_id');
        });
        // 0 = written by the main contractor itself; otherwise the subcontractor company that submitted it
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->unsignedBigInteger('submitted_by_facility_id')->default(0)->after('product_id');
        });
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->unique(['product_id', 'report_date', 'submitted_by_facility_id'], 'daily_reports_project_date_by_unique');
        });
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'report_date']);
        });
        Schema::table('safety_incidents', function (Blueprint $table) {
            $table->unsignedBigInteger('submitted_by_facility_id')->nullable()->index()->after('product_id');
        });

        Schema::create('workspace_rfis', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedInteger('seq');
            $table->string('number', 30);
            $table->unsignedBigInteger('from_facility_id');
            $table->unsignedBigInteger('to_facility_id');
            $table->string('subject');
            $table->text('question');
            $table->text('answer')->nullable();
            $table->string('discipline', 30)->nullable();
            $table->string('priority', 10)->default('normal');           // low | normal | high | urgent
            $table->string('status', 12)->default('open');               // open | answered | closed
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('answered_by')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'seq']);
        });

        Schema::create('workspace_correspondences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('type', 15);                                  // letter | transmittal | instruction | notice
            $table->unsignedInteger('seq');
            $table->string('number', 30);
            $table->unsignedBigInteger('from_facility_id');
            $table->unsignedBigInteger('to_facility_id');
            $table->unsignedBigInteger('reply_to_id')->nullable();
            $table->string('subject');
            $table->text('body')->nullable();
            $table->string('status', 15)->default('sent');               // sent | acknowledged | closed
            $table->date('response_due')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'type', 'seq']);
        });

        Schema::create('workspace_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('owner_facility_id');
            $table->string('code', 60)->nullable();
            $table->string('title');
            $table->string('discipline', 30)->nullable();
            $table->string('visibility', 10)->default('all');            // all | host (owner + main contractor only)
            $table->string('attachable_type', 60)->nullable();
            $table->unsignedBigInteger('attachable_id')->nullable();
            $table->unsignedInteger('current_revision')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['attachable_type', 'attachable_id']);
        });
        Schema::create('workspace_document_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_document_id')->constrained('workspace_documents')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('note', 500)->nullable();
            $table->string('status', 15)->default('for_review');         // for_review | approved | rejected | superseded
            $table->string('review_note', 500)->nullable();
            $table->unsignedBigInteger('uploaded_by_facility_id');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_document_id', 'revision'], 'ws_doc_rev_unique');
        });

        Schema::create('workspace_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('facility_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action', 40);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_activities');
        Schema::dropIfExists('workspace_document_revisions');
        Schema::dropIfExists('workspace_documents');
        Schema::dropIfExists('workspace_correspondences');
        Schema::dropIfExists('workspace_rfis');
        Schema::table('safety_incidents', fn (Blueprint $t) => $t->dropColumn('submitted_by_facility_id'));
        Schema::table('daily_reports', function (Blueprint $t) {
            $t->unique(['product_id', 'report_date']);
        });
        Schema::table('daily_reports', function (Blueprint $t) {
            $t->dropUnique('daily_reports_project_date_by_unique');
            $t->dropColumn('submitted_by_facility_id');
        });
        Schema::table('project_phases', fn (Blueprint $t) => $t->dropColumn('assigned_facility_id'));
        Schema::table('journal_entries', fn (Blueprint $t) => $t->dropColumn(['counterpart_facility_id', 'counterpart_journal_id']));
        Schema::table('payment_certificates', fn (Blueprint $t) => $t->dropColumn(['submitted_by_facility_id', 'submitted_at', 'review_status', 'review_note', 'reviewed_by', 'journal_entry_id', 'counterpart_journal_id', 'counterpart_invoice_id']));
        Schema::table('variation_orders', fn (Blueprint $t) => $t->dropColumn(['subcontract_id', 'acceptance_status', 'responded_by', 'responded_at', 'response_note']));
        Schema::table('subcontracts', fn (Blueprint $t) => $t->dropColumn(['acceptance_status', 'responded_by', 'responded_at', 'response_note']));
        Schema::dropIfExists('project_members');
    }
};
