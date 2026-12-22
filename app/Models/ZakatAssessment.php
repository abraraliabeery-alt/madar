<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** إقرار الزكاة السنوي لمنشأة: الوعاء الزكوي المحسوب من الدفاتر، تعديلات المستخدم، والقيد. */
class ZakatAssessment extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'fiscal_year', 'period_start', 'period_end', 'method', 'rate', 'lines', 'overrides',
        'adjusted_net_profit', 'zakat_base', 'saudi_share_pct', 'zakatable_base', 'zakat_due', 'status',
        'journal_entry_id', 'posted_at', 'posted_by', 'created_by', 'notes',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'rate' => 'decimal:6',
        'lines' => 'array',
        'overrides' => 'array',
        'adjusted_net_profit' => 'decimal:2',
        'zakat_base' => 'decimal:2',
        'saudi_share_pct' => 'decimal:3',
        'zakatable_base' => 'decimal:2',
        'zakat_due' => 'decimal:2',
        'posted_at' => 'datetime',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    public function journal()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }
}
