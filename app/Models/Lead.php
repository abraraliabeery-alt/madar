<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes, \App\Models\Concerns\HasCustomFields, \App\Models\Concerns\TranslatesFields;

    const STAGE_NEW = 'new';
    const STAGE_CONTACTED = 'contacted';
    const STAGE_VIEWING = 'viewing';
    const STAGE_NEGOTIATION = 'negotiation';
    const STAGE_WON = 'won';
    const STAGE_LOST = 'lost';

    const STAGES = [
        'new' => 'جديد',
        'contacted' => 'تم التواصل',
        'viewing' => 'معاينة',
        'negotiation' => 'تفاوض',
        'won' => 'تم الإغلاق',
        'lost' => 'مفقود',
    ];

    const SOURCES = [
        'website' => 'الموقع',
        'phone' => 'اتصال',
        'walkin' => 'زيارة مكتب',
        'referral' => 'ترشيح',
        'social' => 'تواصل اجتماعي',
        'other' => 'أخرى',
    ];

    const OPEN_STAGES = ['new', 'contacted', 'viewing', 'negotiation'];

    const LOST_REASONS = [
        'price' => 'السعر',
        'competitor' => 'اختار منافسا',
        'no_budget' => 'لا توجد ميزانية',
        'no_response' => 'لم يعد يرد',
        'timing' => 'التوقيت غير مناسب',
        'other' => 'أخرى',
    ];

    protected static function booted(): void
    {
        static::updating(function (Lead $lead) {
            if ($lead->isDirty('stage') && $lead->stage !== self::STAGE_LOST) {
                $lead->lost_reason = null;
            }
        });
        // Every stage move shows in the lead's activity log, whoever made it
        static::updated(function (Lead $lead) {
            if (!$lead->wasChanged('stage')) {
                return;
            }
            $label = fn ($stage) => isset(self::STAGES[$stage]) ? __(self::STAGES[$stage]) : (string) $stage;
            $body = __('تغيرت المرحلة من «:from» إلى «:to»', ['from' => $label($lead->getOriginal('stage')), 'to' => $label($lead->stage)]);
            if ($lead->stage === self::STAGE_LOST && $lead->lost_reason) {
                $body .= ' — ' . __('السبب') . ': ' . $lead->lostReasonLabel();
            }
            LeadActivity::create(['lead_id' => $lead->id, 'user_id' => \Illuminate\Support\Facades\Auth::id(), 'type' => 'note', 'body' => $body]);
        });
    }

    protected $fillable = [
        'facility_id',
        'name',
        'phone',
        'email',
        'source',
        'stage',
        'lost_reason',
        'interest_type',
        'project_type',
        'location',
        'product_id',
        'quote_id',
        'facility_tender_id',
        'assigned_to',
        'budget',
        'notes',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function assignedTo()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function activities()
    {
        // id breaks the tie between entries of the same second (a stage move and its note)
        return $this->hasMany(LeadActivity::class)->latest()->latest('id');
    }

    /** Scheduled follow-ups not done yet, the earliest first (an overdue one stays here until it is done). */
    public function nextFollowUp()
    {
        return $this->hasMany(LeadActivity::class)
            ->whereNotNull('follow_up_at')
            ->whereNull('completed_at')
            ->orderBy('follow_up_at');
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function tender()
    {
        return $this->belongsTo(FacilityTender::class, 'facility_tender_id');
    }

    public function stageLabel(): string
    {
        return isset(self::STAGES[$this->stage]) ? __(self::STAGES[$this->stage]) : (string) $this->stage;
    }

    public function lostReasonLabel(): string
    {
        return isset(self::LOST_REASONS[$this->lost_reason]) ? __(self::LOST_REASONS[$this->lost_reason]) : (string) $this->lost_reason;
    }

    public function translations()
    {
        return $this->hasMany(LeadTranslation::class);
    }
}
