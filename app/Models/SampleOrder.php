<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sample requested for a client and made by the company's own factory. */
class SampleOrder extends Model
{
    use Concerns\Auditable, Concerns\HasCustomFields, Concerns\TranslatesFields;

    /** status => Arabic label (translated with __() where shown) */
    public const STATUSES = [
        'draft' => 'مسودة',
        'pending_finance' => 'بانتظار الموافقة المالية',
        'sent_to_factory' => 'مرسلة للمصنع',
        'in_progress' => 'قيد التصنيع',
        'ready' => 'جاهزة',
        'handed_to_sales' => 'سلمت للمبيعات',
        'presented' => 'معروضة على العميل',
        'approved' => 'اعتمدها العميل',
        'needs_change' => 'العميل طلب تعديلا',
        'rework' => 'إعادة تصنيع',
        'rejected' => 'مرفوضة',
        'closed' => 'مغلقة',
    ];

    /** statuses that still need someone to act */
    public const OPEN = ['draft', 'pending_finance', 'sent_to_factory', 'in_progress', 'ready', 'handed_to_sales', 'presented', 'needs_change', 'rework'];

    protected $fillable = [
        'facility_id', 'number', 'title', 'description', 'client_id', 'client_name', 'client_phone', 'lead_id', 'product_id',
        'requested_by', 'assigned_to', 'due_date', 'cost', 'is_free', 'invoice_id', 'status', 'closed_at',
    ];

    protected $casts = ['due_date' => 'date', 'cost' => 'decimal:2', 'is_free' => 'boolean', 'closed_at' => 'datetime'];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityClient()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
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
        return $this->hasMany(SampleOrderEvent::class)->orderBy('id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The sample's photo lives on the public disk at samples/{facility}/{id}.{ext}.
     * sample_orders has no image column, so the file name itself is the link.
     */
    public const IMAGE_DIR = 'samples';

    public function imagePath(): ?string
    {
        if (!$this->exists) {
            return null;
        }
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $path = self::IMAGE_DIR . "/{$this->facility_id}/{$this->id}.{$ext}";
            if ($disk->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public function imageUrl(): ?string
    {
        $path = $this->imagePath();

        // the public disk's root is public/ itself, so the file is served from the site root
        return $path ? asset($path) . '?v=' . \Illuminate\Support\Facades\Storage::disk('public')->lastModified($path) : null;
    }

    public function storeImage(\Illuminate\Http\UploadedFile $file): void
    {
        $this->deleteImage();
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $file->storeAs(self::IMAGE_DIR . "/{$this->facility_id}", "{$this->id}.{$ext}", 'public');
    }

    public function deleteImage(): void
    {
        if (!$this->exists) {
            return;
        }
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete(self::IMAGE_DIR . "/{$this->facility_id}/{$this->id}.{$ext}");
        }
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function needsFinance(): bool
    {
        return !$this->is_free && (float) $this->cost > 0;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'needs_change'], true);
    }
    public function translations()
    {
        return $this->hasMany(SampleOrderTranslation::class);
    }
}
