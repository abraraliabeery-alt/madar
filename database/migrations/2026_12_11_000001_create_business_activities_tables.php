<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A frozen copy of the catalogue as it was when this migration was written: a migration must not
     * depend on model code that may change later. code => [icon, sort, [locale => [name, description]]]
     */
    private const DEFAULTS = [
        'real_estate' => ['fa-city', 10, [
            'ar' => ['العقارات', 'بيع وتأجير وإدارة الأملاك والتطوير العقاري'],
            'en' => ['Real estate', 'Sales, leasing, property management and development'],
            'ur' => ['رئیل اسٹیٹ', 'فروخت، کرایہ داری، جائیداد کا انتظام اور ترقی'],
            'zh' => ['房地产', '销售、租赁、物业管理与开发'],
        ]],
        'contracting' => ['fa-helmet-safety', 20, [
            'ar' => ['المقاولات', 'مشاريع التنفيذ والمستخلصات ومقاولو الباطن'],
            'en' => ['Contracting', 'Construction projects, payment certificates and subcontractors'],
            'ur' => ['ٹھیکیداری', 'تعمیراتی منصوبے، ادائیگی سرٹیفکیٹس اور ذیلی ٹھیکیدار'],
            'zh' => ['工程承包', '施工项目、进度款与分包商'],
        ]],
        'manufacturing' => ['fa-industry', 30, [
            'ar' => ['التصنيع والمصانع', 'العينات وأوامر العمل والإنتاج والجودة'],
            'en' => ['Manufacturing & factories', 'Samples, work orders, production and quality'],
            'ur' => ['مینوفیکچرنگ اور فیکٹریاں', 'نمونے، ورک آرڈرز، پیداوار اور معیار'],
            'zh' => ['制造与工厂', '样品、工单、生产与质检'],
        ]],
        'showroom' => ['fa-store', 40, [
            'ar' => ['المعارض والتجزئة', 'معارض الأثاث وغيرها: كتالوج وعروض أسعار ومبيعات وتسليم'],
            'en' => ['Showrooms & retail', 'Furniture and other showrooms: catalogue, quotations, sales and delivery'],
            'ur' => ['شو رومز اور ریٹیل', 'فرنیچر اور دیگر شو رومز: کیٹلاگ، کوٹیشنز، فروخت اور ڈیلیوری'],
            'zh' => ['展厅与零售', '家具等展厅：产品目录、报价、销售与交付'],
        ]],
    ];

    /** Platform mode of a company's category => the activities it already runs. */
    private const MODE_ACTIVITIES = [
        'real_estate' => ['real_estate'],
        'contracting' => ['contracting'],
        'lifecycle' => ['real_estate', 'contracting'],
    ];

    public function up(): void
    {
        // The catalogue of business activities (real estate, contracting, manufacturing, showrooms, ...):
        // data, not code, so a new sector is a new row with its translations.
        Schema::create('business_activities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('icon', 60)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_activity_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_activity_id')->constrained('business_activities')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['business_activity_id', 'locale'], 'business_activity_locale_unique');
        });

        // Which activities each company has switched on (one company may run several)
        Schema::create('facility_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->foreignId('business_activity_id')->constrained('business_activities')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['facility_id', 'business_activity_id'], 'facility_activity_unique');
        });

        $this->seedDefaults();
        $this->backfillFromCategories();
    }

    private function seedDefaults(): void
    {
        $now = now();
        foreach (self::DEFAULTS as $code => [$icon, $sort, $names]) {
            $id = DB::table('business_activities')->where('code', $code)->value('id')
                ?? DB::table('business_activities')->insertGetId(['code' => $code, 'icon' => $icon, 'sort' => $sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($names as $locale => [$name, $description]) {
                DB::table('business_activity_translations')->insertOrIgnore([
                    'business_activity_id' => $id, 'locale' => $locale, 'name' => $name, 'description' => $description,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    /** Record what each existing company already does, from its category's platform mode. */
    private function backfillFromCategories(): void
    {
        $ids = DB::table('business_activities')->pluck('id', 'code');
        $rows = DB::table('facilities')
            ->join('facility_categories', 'facility_categories.id', '=', 'facilities.facility_category_id')
            ->select('facilities.id as facility_id', 'facility_categories.platform_mode as mode')
            ->get();
        foreach ($rows as $row) {
            foreach (self::MODE_ACTIVITIES[$row->mode] ?? [] as $code) {
                if (isset($ids[$code])) {
                    DB::table('facility_activities')->insertOrIgnore([
                        'facility_id' => $row->facility_id, 'business_activity_id' => $ids[$code],
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_activities');
        Schema::dropIfExists('business_activity_translations');
        Schema::dropIfExists('business_activities');
    }
};
