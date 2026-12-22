<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A heavy report prepared in the background; the file is kept for KEEP_DAYS days. */
class ReportRun extends Model
{
    public const REPORTS = [
        'general_ledger' => ['دفتر الأستاذ العام (كل الحركات)', 'General ledger (all lines)'],
        'trial_balance' => ['ميزان المراجعة', 'Trial balance'],
        'invoices' => ['سجل الفواتير', 'Invoices register'],
    ];

    public const KEEP_DAYS = 7;

    protected $fillable = ['facility_id', 'user_id', 'report', 'params', 'status', 'file_path', 'file_size', 'row_count', 'error', 'started_at', 'finished_at'];

    protected $casts = [
        'params' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::REPORTS[$this->report][app()->getLocale() === 'ar' ? 0 : 1] ?? $this->report;
    }
}
