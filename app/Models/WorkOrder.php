<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A production order of the company's own factory. */
class WorkOrder extends Model
{
    use Concerns\Auditable, Concerns\HasCustomFields, Concerns\TranslatesFields;

    /** status => Arabic label (translated with __() where shown) */
    public const STATUSES = [
        'draft' => 'مسودة',
        'released' => 'صدر للمصنع',
        'in_production' => 'قيد الإنتاج',
        'quality_check' => 'بانتظار فحص الجودة',
        'completed' => 'مكتمل ومعتمد',
        'delivered' => 'سلم للعميل',
        'cancelled' => 'ملغى',
    ];

    public const PRIORITIES = ['low' => 'منخفضة', 'normal' => 'عادية', 'high' => 'عالية', 'urgent' => 'عاجلة'];

    protected $fillable = [
        'facility_id', 'number', 'title', 'description', 'client_id', 'client_name', 'sample_order_id', 'product_id', 're_project_id', 'requested_by',
        'assigned_to', 'due_date', 'priority', 'status', 'started_at', 'completed_at',
    ];

    protected $casts = ['due_date' => 'date', 'started_at' => 'datetime', 'completed_at' => 'datetime'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function sample()
    {
        return $this->belongsTo(SampleOrder::class, 'sample_order_id');
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function reProject()
    {
        return $this->belongsTo(ReProject::class, 're_project_id');
    }

    public function projectTitle(): ?string
    {
        if ($this->project) {
            return ($this->project->translations->firstWhere('locale', app()->getLocale()) ?? $this->project->translations->first())?->title;
        }

        return $this->reProject ? __('مشروع تطوير') . ' #' . $this->reProject->id : null;
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function items()
    {
        return $this->hasMany(WorkOrderItem::class)->orderBy('sort')->orderBy('id');
    }

    public function productions()
    {
        return $this->hasMany(WorkOrderProduction::class)->orderByDesc('id');
    }

    public function materials()
    {
        return $this->hasMany(InventoryMovement::class)->orderByDesc('id');
    }

    public function events()
    {
        return $this->hasMany(WorkOrderEvent::class)->orderBy('id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    /** Overall progress 0-100: produced quantity against ordered quantity, capped per line. */
    public function progress(): int
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $ordered = (float) $items->sum('quantity');

        return $ordered > 0 ? (int) round($items->sum(fn ($i) => min((float) $i->produced_qty, (float) $i->quantity)) / $ordered * 100) : 0;
    }
    public function translations()
    {
        return $this->hasMany(WorkOrderTranslation::class);
    }
}
