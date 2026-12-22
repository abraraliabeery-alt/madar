<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** شركة مدعوة إلى مساحة عمل مشروع (مقاول باطن، استشاري، مورد، ممثل مالك) بدورها ونطاقها. */
class ProjectMember extends Model
{
    use \App\Models\Concerns\Auditable;

    /** What a member may use in the workspace. */
    public const MODULES = ['rfis', 'correspondence', 'documents', 'schedule', 'daily', 'safety', 'certificates'];

    protected $fillable = ['product_id', 'host_facility_id', 'member_facility_id', 'role', 'subcontract_id', 'scope', 'status', 'invite_email', 'message', 'invited_by', 'responded_by', 'responded_at'];

    protected $casts = ['scope' => 'array', 'responded_at' => 'datetime'];

    public static function roleLabels(): array
    {
        return ['subcontractor' => __('مقاول باطن'), 'consultant' => __('استشاري'), 'supplier' => __('مورد'), 'client_rep' => __('ممثل المالك')];
    }

    public static function statusLabels(): array
    {
        return ['invited' => __('مدعو'), 'active' => __('نشط'), 'declined' => __('رفض الدعوة'), 'removed' => __('أزيل')];
    }

    public static function moduleLabels(): array
    {
        return ['rfis' => __('طلبات الاستيضاح'), 'correspondence' => __('المراسلات'), 'documents' => __('المستندات'), 'schedule' => __('الجدول الزمني'),
            'daily' => __('التقارير اليومية'), 'safety' => __('السلامة'), 'certificates' => __('المستخلصات')];
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function host()
    {
        return $this->belongsTo(Facility::class, 'host_facility_id');
    }

    public function member()
    {
        return $this->belongsTo(Facility::class, 'member_facility_id');
    }

    public function subcontract()
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function allows(string $module): bool
    {
        $modules = $this->scope['modules'] ?? self::MODULES;

        return in_array($module, $modules, true);
    }
}
