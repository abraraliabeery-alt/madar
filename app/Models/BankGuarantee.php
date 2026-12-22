<?php

namespace App\Models;

use App\Models\Concerns\TranslatesFields;
use Illuminate\Database\Eloquent\Model;

/**
 * خطاب ضمان بنكي: ابتدائي مع العرض، نهائي للعقد، ضمان الدفعة المقدمة، أو بديل الضمان المحتجز.
 * "Expired" is not stored: an active guarantee past its expiry date reads as expired.
 */
class BankGuarantee extends Model
{
    use \App\Models\Concerns\Auditable;
    use TranslatesFields, \App\Models\Concerns\HasCustomFields;

    public const TYPES = ['bid', 'performance', 'advance_payment', 'retention', 'other'];

    /** Usual Saudi rates used to prefill the form (editable): bid 1–2% of the bid, final 5% of the contract. */
    public const DEFAULT_RATES = ['bid' => 1, 'performance' => 5, 'advance_payment' => 100, 'retention' => 100, 'other' => null];

    protected $fillable = [
        'facility_id', 'type', 'product_id', 'contract_id', 'tender_reference', 'guarantee_number', 'amount', 'rate', 'base_amount',
        'issue_date', 'expiry_date', 'status', 'cash_margin', 'commission', 'released_at', 'claimed_at', 'history', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2', 'rate' => 'decimal:2', 'base_amount' => 'decimal:2', 'cash_margin' => 'decimal:2', 'commission' => 'decimal:2',
        'issue_date' => 'date', 'expiry_date' => 'date', 'released_at' => 'datetime', 'claimed_at' => 'datetime', 'history' => 'array',
    ];

    public static function typeLabels(): array
    {
        return [
            'bid' => __('ضمان ابتدائي'),
            'performance' => __('ضمان نهائي'),
            'advance_payment' => __('ضمان الدفعة المقدمة'),
            'retention' => __('ضمان بديل المحتجز'),
            'other' => __('ضمان آخر'),
        ];
    }

    public static function statusLabels(): array
    {
        return ['active' => __('ساري'), 'expired' => __('منتهي'), 'released' => __('مفرج عنه'), 'claimed' => __('مسيل')];
    }

    public function translations()
    {
        return $this->hasMany(BankGuaranteeTranslation::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function project()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function scopeActive($q)
    {
        return $q->where('status', 'active');
    }

    /** Active guarantees expiring within $days (or already past expiry). */
    public function scopeExpiringWithin($q, int $days)
    {
        return $q->where('status', 'active')->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString());
    }

    public function getDisplayStatusAttribute(): string
    {
        return $this->status === 'active' && $this->expiry_date && $this->expiry_date->lt(today()) ? 'expired' : $this->status;
    }

    /** Days left to expiry (negative once expired), null when open-ended or no longer active. */
    public function getDaysLeftAttribute(): ?int
    {
        return $this->status === 'active' && $this->expiry_date ? (int) today()->diffInDays($this->expiry_date, false) : null;
    }

    public function addHistory(string $action, array $data = []): void
    {
        $h = $this->history ?? [];
        $h[] = ['action' => $action, 'at' => now()->toDateTimeString(), 'by' => \Illuminate\Support\Facades\Auth::id()] + $data;
        $this->history = $h;
    }
}
