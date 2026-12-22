<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** السنة المالية: open until its year-end close posts the closing journal and locks its periods. */
class FiscalYear extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = ['facility_id', 'year', 'start_date', 'end_date', 'status', 'net_profit', 'closing_journal_id', 'period_statuses', 'closed_at', 'closed_by'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'net_profit' => 'decimal:2', 'period_statuses' => 'array', 'closed_at' => 'datetime'];

    public function closingJournal()
    {
        return $this->belongsTo(JournalEntry::class, 'closing_journal_id');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
