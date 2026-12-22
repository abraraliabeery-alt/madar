<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An installation order: the company's team installs finished goods at the client's site. */
class InstallationOrder extends Model
{
    use Concerns\Auditable, Concerns\HasCustomFields, Concerns\TranslatesFields;

    public const STATUSES = [
        'draft' => 'مسودة',
        'scheduled' => 'مجدول',
        'in_progress' => 'التركيب جار',
        'installed' => 'اكتمل التركيب',
        'accepted' => 'استلمه العميل',
        'cancelled' => 'ملغى',
    ];

    protected $fillable = [
        'facility_id', 'number', 'title', 'description', 'work_order_id', 'client_id', 'client_name', 'client_phone',
        'site_address', 'product_id', 're_project_id', 'requested_by', 'assigned_to', 'scheduled_date', 'status',
    ];

    protected $casts = ['scheduled_date' => 'date'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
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

    public function events()
    {
        return $this->hasMany(InstallationOrderEvent::class)->orderBy('id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }
    public function translations()
    {
        return $this->hasMany(InstallationOrderTranslation::class);
    }
}
