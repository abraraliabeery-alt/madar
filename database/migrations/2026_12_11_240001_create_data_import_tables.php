<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data migration wizard (Excel/CSV): each committed import is a batch that remembers every record
 * it created, so the whole batch can be rolled back. Customers also get VAT / CR numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity', 30);
            $table->string('file_name')->nullable();
            $table->string('status', 15)->default('committed');   // committed | rolled_back
            $table->json('options')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('summary')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['facility_id', 'created_at']);
        });

        Schema::create('import_batch_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->string('record_table', 64);
            $table->unsignedBigInteger('record_id');
            $table->index(['record_table', 'record_id']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            if (!Schema::hasColumn('tenants', 'vat_number')) {
                $table->string('vat_number', 20)->nullable()->after('national_id');
            }
            if (!Schema::hasColumn('tenants', 'cr_number')) {
                $table->string('cr_number', 20)->nullable()->after('national_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            foreach (['vat_number', 'cr_number'] as $c) {
                if (Schema::hasColumn('tenants', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('import_batch_records');
        Schema::dropIfExists('import_batches');
    }
};
