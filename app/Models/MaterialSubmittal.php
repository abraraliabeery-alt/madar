<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A material submitted for approval (طلب اعتماد مادة), with its revisions. */
class MaterialSubmittal extends Model
{
    use \App\Models\Concerns\Auditable, \App\Models\Concerns\TranslatesFields;

    public const STATUSES = [
        'draft' => 'مسودة',
        'submitted' => 'بانتظار المراجعة',
        'approved' => 'معتمد',
        'approved_as_noted' => 'معتمد بملاحظات',
        'revise_resubmit' => 'يعدل ويعاد تقديمه',
        'rejected' => 'مرفوض',
    ];

    /** The results a reviewer can give a submitted revision. */
    public const REVIEW_RESULTS = ['approved', 'approved_as_noted', 'revise_resubmit', 'rejected'];

    public const STATUS_COLORS = [
        'draft' => 'bg-gray-100 text-gray-700',
        'submitted' => 'bg-amber-100 text-amber-800',
        'approved' => 'bg-green-100 text-green-800',
        'approved_as_noted' => 'bg-teal-100 text-teal-800',
        'revise_resubmit' => 'bg-orange-100 text-orange-800',
        'rejected' => 'bg-red-100 text-red-800',
    ];

    protected $fillable = ['facility_id', 'product_id', 'boq_item_id', 'supplier_id', 'number', 'title', 'description', 'manufacturer', 'spec_section', 'status', 'current_revision', 'due_date', 'created_by'];

    protected $casts = ['due_date' => 'date', 'current_revision' => 'integer'];

    public function revisions()
    {
        return $this->hasMany(MaterialSubmittalRevision::class)->orderByDesc('revision');
    }

    public function currentRevision()
    {
        return $this->hasOne(MaterialSubmittalRevision::class)->where('revision', $this->current_revision);
    }

    public function latestRevision(): ?MaterialSubmittalRevision
    {
        return $this->revisions()->where('revision', $this->current_revision)->first();
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'bg-gray-100 text-gray-700';
    }

    /** A new revision is needed after these results. */
    public function canResubmit(): bool
    {
        return in_array($this->status, ['revise_resubmit', 'rejected'], true);
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, ['draft', 'submitted', 'revise_resubmit'], true) && $this->due_date && $this->due_date->lt(today());
    }

    public function translations()
    {
        return $this->hasMany(MaterialSubmittalTranslation::class);
    }
}
