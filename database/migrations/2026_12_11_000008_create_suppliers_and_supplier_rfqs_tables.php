<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company's own supplier register, requests for quotation sent to several suppliers and the
 * quotes they returned (compared side by side, the chosen one becomes a purchase order).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('name');
            $table->string('category', 100)->nullable();          // e.g. concrete, steel, electrical — free text per company
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('cr_number', 20)->nullable();
            $table->string('iban', 34)->nullable();
            $table->text('address')->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['facility_id', 'is_active']);
            $table->index(['facility_id', 'name']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier_facility_id')->constrained('suppliers')->nullOnDelete();
        });

        Schema::create('supplier_rfqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('number', 40);
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('open');         // open | awarded | cancelled
            $table->unsignedBigInteger('awarded_quote_id')->nullable();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['facility_id', 'number']);
            $table->index(['facility_id', 'status']);
        });

        Schema::create('supplier_rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_rfq_id')->constrained('supplier_rfqs')->cascadeOnDelete();
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('supplier_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_rfq_id')->constrained('supplier_rfqs')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->decimal('tax_rate', 6, 2)->default(15);
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('tax_amount', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['supplier_rfq_id', 'supplier_id']);
        });

        Schema::create('supplier_quote_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quote_id')->constrained('supplier_quotes')->cascadeOnDelete();
            $table->foreignId('supplier_rfq_item_id')->constrained('supplier_rfq_items')->cascadeOnDelete();
            $table->decimal('unit_price', 16, 4);
            $table->decimal('total', 16, 2);
            $table->timestamps();
            $table->unique(['supplier_quote_id', 'supplier_rfq_item_id'], 'supplier_quote_line_unique');
        });

        $this->backfillSuppliers();
    }

    /**
     * Existing orders typed a local supplier by name: give each company a register entry per name and link them.
     * supplier_name / supplier_phone stay on the orders as they were. Safe to run again (only unlinked orders).
     */
    public function backfillSuppliers(): void
    {
        $now = now();
        $names = DB::table('purchase_orders')->whereNull('supplier_id')->whereNotNull('supplier_name')->where('supplier_name', '!=', '')
            ->select('facility_id', 'supplier_name', DB::raw('MAX(supplier_phone) as phone'))
            ->groupBy('facility_id', 'supplier_name')->get();
        foreach ($names as $row) {
            $id = DB::table('suppliers')->where('facility_id', $row->facility_id)->where('name', trim($row->supplier_name))->value('id')
                ?? DB::table('suppliers')->insertGetId([
                'facility_id' => $row->facility_id, 'name' => trim($row->supplier_name), 'phone' => $row->phone,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('purchase_orders')->where('facility_id', $row->facility_id)->where('supplier_name', $row->supplier_name)
                ->whereNull('supplier_id')->update(['supplier_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quote_lines');
        Schema::dropIfExists('supplier_quotes');
        Schema::dropIfExists('supplier_rfq_items');
        Schema::dropIfExists('supplier_rfqs');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::dropIfExists('suppliers');
    }
};
