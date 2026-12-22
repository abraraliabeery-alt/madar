<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSubmission extends Model
{
    public const STATUS_NEW = 'new';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'name',
        'phone',
        'email',
        'city',
        'project_type',
        'title',
        'description',
        'budget',
        'due_date',
        'status',
        'admin_notes',
        'execution_request_id',
        'user_id',
        'ip',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'due_date' => 'date',
    ];

    public static function statuses(): array
    {
        return [
            self::STATUS_NEW => __('جديد'),
            self::STATUS_CONTACTED => __('تم التواصل'),
            self::STATUS_PUBLISHED => __('منشور في السوق'),
            self::STATUS_REJECTED => __('مرفوض'),
        ];
    }

    public static function projectTypes(): array
    {
        return [
            'construction' => __('بناء جديد'),
            'finishing' => __('تشطيبات'),
            'renovation' => __('ترميم وتجديد'),
            'mep' => __('كهرباء وسباكة وتكييف'),
            'maintenance' => __('صيانة وتشغيل'),
            'design' => __('تصميم وإشراف هندسي'),
            'supply' => __('توريد مواد'),
            'other' => __('أخرى'),
        ];
    }

    public function executionRequest()
    {
        return $this->belongsTo(ExecutionRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getProjectTypeLabelAttribute(): ?string
    {
        return self::projectTypes()[$this->project_type] ?? $this->project_type;
    }
}
