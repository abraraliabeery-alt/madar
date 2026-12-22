<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fixed assets register (IAS 16): categories, assets, monthly depreciation, disposal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('code', 30);
            $table->unsignedSmallInteger('useful_life_months')->default(60);   // 0 = not depreciated (land)
            $table->string('method', 20)->default('straight_line');           // straight_line | declining_balance
            $table->decimal('declining_factor', 5, 2)->default(2);            // 2 = double-declining
            $table->decimal('residual_percent', 5, 2)->default(0);
            $table->string('cost_account', 20);
            $table->string('accumulated_account', 20)->nullable();
            $table->string('expense_account', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['facility_id', 'code']);
        });
        Schema::create('asset_category_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_category_id')->constrained('asset_categories')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->timestamps();
            $table->unique(['asset_category_id', 'locale']);
        });

        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->foreignId('asset_category_id')->constrained('asset_categories');
            $table->string('asset_number', 30);
            $table->string('serial_number', 100)->nullable();
            $table->date('acquisition_date');
            $table->date('depreciation_start');
            $table->decimal('cost', 16, 2);
            $table->decimal('residual_value', 16, 2)->default(0);
            $table->unsignedSmallInteger('useful_life_months')->default(0);
            $table->string('method', 20)->default('straight_line');
            $table->decimal('declining_factor', 5, 2)->default(2);
            $table->decimal('opening_accumulated', 16, 2)->default(0);        // depreciation before the register (migrated assets)
            $table->decimal('accumulated_depreciation', 16, 2)->default(0);   // total incl. opening
            $table->unsignedBigInteger('cost_center_id')->nullable()->index();
            $table->unsignedBigInteger('product_id')->nullable()->index();    // project the asset works on
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('funding_account', 20)->nullable();                // credited on acquisition (2100 supplier / 1200 bank)
            $table->string('status', 20)->default('active');                  // active | fully_depreciated | disposed
            $table->date('disposed_at')->nullable();
            $table->decimal('disposal_proceeds', 16, 2)->nullable();
            $table->decimal('disposal_gain_loss', 16, 2)->nullable();
            $table->unsignedBigInteger('acquisition_journal_id')->nullable();
            $table->unsignedBigInteger('disposal_journal_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['facility_id', 'asset_number']);
        });
        Schema::create('fixed_asset_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['fixed_asset_id', 'locale']);
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->foreignId('fixed_asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->string('period', 7);                                      // YYYY-MM
            $table->decimal('amount', 16, 2);
            $table->decimal('book_value_after', 16, 2);
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->timestamps();
            $table->unique(['fixed_asset_id', 'period']);
        });

        Schema::table('equipment', function (Blueprint $table) {
            $table->unsignedBigInteger('fixed_asset_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('equipment', fn (Blueprint $t) => $t->dropColumn('fixed_asset_id'));
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('fixed_asset_translations');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('asset_category_translations');
        Schema::dropIfExists('asset_categories');
    }
};
