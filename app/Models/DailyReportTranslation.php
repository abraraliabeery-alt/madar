<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportTranslation extends Model
{
    protected $table = 'daily_report_translations';

    protected $fillable = ['daily_report_id', 'locale', 'work_done', 'obstacles', 'notes'];
}
