<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A line of business a company can run (real estate, contracting, manufacturing, retail showrooms, ...).
 * Rows are data: adding a sector never needs a code change, only (later) the screens that belong to it.
 */
class BusinessActivity extends Model
{
    use TranslatesFields;

    protected $fillable = ['code', 'icon', 'sort', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort' => 'integer'];

    /** code => [icon, sort, [locale => [name, description]]] */
    public const DEFAULTS = [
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
    public const MODE_ACTIVITIES = [
        'real_estate' => ['real_estate'],
        'contracting' => ['contracting'],
        'lifecycle' => ['real_estate', 'contracting'],
    ];

    public function translations()
    {
        return $this->hasMany(BusinessActivityTranslation::class);
    }

    public function facilities()
    {
        return $this->belongsToMany(Facility::class, 'facility_activities')->withTimestamps();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function name(): string
    {
        return $this->tr('name') ?: $this->code;
    }

    public function description(): ?string
    {
        return $this->tr('description');
    }

    /** Insert any default activity that is missing (never touches rows an admin has edited). */
    public static function seedDefaults(): void
    {
        foreach (self::DEFAULTS as $code => [$icon, $sort, $names]) {
            $activity = self::firstOrCreate(['code' => $code], ['icon' => $icon, 'sort' => $sort, 'is_active' => true]);
            foreach ($names as $locale => [$name, $description]) {
                $activity->translations()->firstOrCreate(['locale' => $locale], ['name' => $name, 'description' => $description]);
            }
        }
    }

    /**
     * Record what each existing company already does, from its category's platform mode.
     * Only writes the new table: nothing that decides behaviour today is changed.
     */
    public static function backfillFromCategories(): void
    {
        $ids = self::pluck('id', 'code');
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
}
