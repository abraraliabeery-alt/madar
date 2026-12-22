<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A posted delay penalty run. */
class DelayPenalty extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $table = 'delay_penalties';

    protected $fillable = ['facility_id', 'delay_term_id', 'as_of_date', 'delay_days', 'amount_to_date', 'amount', 'created_by'];

    protected $casts = ['as_of_date' => 'date', 'amount_to_date' => 'decimal:2', 'amount' => 'decimal:2'];

    public function term()
    {
        return $this->belongsTo(DelayTerm::class, 'delay_term_id');
    }
}
