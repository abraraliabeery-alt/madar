<?php

namespace App\Support\Schedule;

/**
 * Writes a project's schedule as MS Project XML (MSPDI), Primavera P6 XML or Primavera XER.
 * Input shape (same as ScheduleReader's output, activities in display order):
 *   ['project' => ['name', 'start', 'finish'], 'activities' => [key => [...]], 'links' => [...]]
 * Dates are whole days on an 8-hour, Sunday–Thursday working calendar (08:00–17:00).
 */
final class ScheduleWriter
{
    public const FORMATS = [
        'mspdi' => ['MS Project XML', 'xml', 'application/xml'],
        'p6xml' => ['Primavera P6 XML', 'xml', 'application/xml'],
        'xer' => ['Primavera XER', 'xer', 'text/plain'],
    ];

    private const HOURS_PER_DAY = 8;

    public static function write(string $format, array $s): string
    {
        return match ($format) {
            'mspdi' => self::mspdi($s),
            'p6xml' => self::p6xml($s),
            'xer' => self::xer($s),
            default => throw new ScheduleException('Unknown format ' . $format),
        };
    }

    /** Working days between two dates inclusive (Sunday–Thursday). */
    public static function workingDays(string $start, string $finish): int
    {
        $d = new \DateTimeImmutable($start);
        $end = new \DateTimeImmutable($finish);
        $n = 0;
        for ($i = 0; $d <= $end && $i < 5000; $i++, $d = $d->modify('+1 day')) {
            if (!in_array((int) $d->format('w'), [5, 6], true)) {
                $n++;
            }
        }

        return $n;
    }

    private static function duration(array $a): int
    {
        return $a['milestone'] ? 0 : max(1, self::workingDays($a['start'], $a['finish']));
    }

    // ---------------------------------------------------------------- MS Project XML

    private static function mspdi(array $s): string
    {
        $w = self::xmlWriter();
        $w->startElement('Project');
        $w->writeAttribute('xmlns', 'http://schemas.microsoft.com/project');
        $w->writeElement('SaveVersion', '14');
        $w->writeElement('Name', (string) $s['project']['name']);
        $w->writeElement('Title', (string) $s['project']['name']);
        $w->writeElement('ScheduleFromStart', '1');
        $w->writeElement('StartDate', $s['project']['start'] . 'T08:00:00');
        $w->writeElement('FinishDate', $s['project']['finish'] . 'T17:00:00');
        $w->writeElement('MinutesPerDay', '480');
        $w->writeElement('MinutesPerWeek', '2400');
        $w->writeElement('DaysPerMonth', '22');
        $w->writeElement('CalendarUID', '1');
        $w->writeElement('DefaultStartTime', '08:00:00');
        $w->writeElement('DefaultFinishTime', '17:00:00');
        $w->writeElement('WeekStartDay', '0');

        // Sunday–Thursday calendar
        $w->startElement('Calendars');
        $w->startElement('Calendar');
        $w->writeElement('UID', '1');
        $w->writeElement('Name', 'Sun-Thu');
        $w->writeElement('IsBaseCalendar', '1');
        $w->startElement('WeekDays');
        for ($day = 1; $day <= 7; $day++) {   // 1 = Sunday … 7 = Saturday
            $w->startElement('WeekDay');
            $w->writeElement('DayType', (string) $day);
            $working = $day <= 5;
            $w->writeElement('DayWorking', $working ? '1' : '0');
            if ($working) {
                $w->startElement('WorkingTimes');
                foreach ([['08:00:00', '12:00:00'], ['13:00:00', '17:00:00']] as [$from, $to]) {
                    $w->startElement('WorkingTime');
                    $w->writeElement('FromTime', $from);
                    $w->writeElement('ToTime', $to);
                    $w->endElement();
                }
                $w->endElement();
            }
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();
        $w->endElement();

        $uids = [];
        $i = 0;
        foreach ($s['activities'] as $key => $a) {
            $uids[$key] = ++$i;
        }
        $preds = [];
        foreach ($s['links'] as $l) {
            $preds[$l['succ']][] = $l;
        }

        $w->startElement('Tasks');
        $w->startElement('Task');
        $w->writeElement('UID', '0');
        $w->writeElement('ID', '0');
        $w->writeElement('Name', (string) $s['project']['name']);
        $w->writeElement('Summary', '1');
        $w->writeElement('OutlineLevel', '0');
        $w->endElement();

        // WBS groups become summary tasks (outline levels), with the span of their activities
        $span = [];
        foreach ($s['activities'] as $a) {
            $path = '';
            foreach ($a['wbs'] !== '' ? explode(' / ', $a['wbs']) : [] as $part) {
                $path = $path === '' ? $part : $path . ' / ' . $part;
                $span[$path] = [min($span[$path][0] ?? $a['start'], $a['start']), max($span[$path][1] ?? $a['finish'], $a['finish'])];
            }
        }
        $summaryUid = count($uids) + 1000;
        $open = [];
        $row = 0;
        foreach ($s['activities'] as $key => $a) {
            $parts = $a['wbs'] !== '' ? explode(' / ', $a['wbs']) : [];
            $common = 0;
            while ($common < count($parts) && ($open[$common] ?? null) === $parts[$common]) {
                $common++;
            }
            $open = array_slice($open, 0, $common);
            for ($lvl = $common; $lvl < count($parts); $lvl++) {
                $open[$lvl] = $parts[$lvl];
                $path = implode(' / ', array_slice($parts, 0, $lvl + 1));
                $w->startElement('Task');
                $w->writeElement('UID', (string) ++$summaryUid);
                $w->writeElement('ID', (string) ++$row);
                $w->writeElement('Name', $parts[$lvl]);
                $w->writeElement('Summary', '1');
                $w->writeElement('OutlineLevel', (string) ($lvl + 1));
                $w->writeElement('Start', $span[$path][0] . 'T08:00:00');
                $w->writeElement('Finish', $span[$path][1] . 'T17:00:00');
                $w->endElement();
            }
            $dur = self::duration($a);
            $w->startElement('Task');
            $w->writeElement('UID', (string) $uids[$key]);
            $w->writeElement('ID', (string) ++$row);
            $w->writeElement('Name', $a['name']);
            $w->writeElement('Type', '1');
            $w->writeElement('IsNull', '0');
            $w->writeElement('WBS', (string) ($a['code'] ?: $uids[$key]));
            $w->writeElement('OutlineLevel', (string) (count($parts) + 1));
            $w->writeElement('Start', $a['start'] . 'T08:00:00');
            $w->writeElement('Finish', $a['finish'] . 'T17:00:00');
            $w->writeElement('Duration', 'PT' . ($dur * self::HOURS_PER_DAY) . 'H0M0S');
            $w->writeElement('DurationFormat', '7');
            $w->writeElement('Milestone', $a['milestone'] ? '1' : '0');
            $w->writeElement('Summary', '0');
            $w->writeElement('PercentComplete', (string) (int) $a['percent']);
            $w->writeElement('ConstraintType', '4');   // start no earlier than: keeps the dates as planned here
            $w->writeElement('ConstraintDate', $a['start'] . 'T08:00:00');
            $w->writeElement('CalendarUID', '-1');
            if (!empty($a['boq_codes'])) {
                $w->writeElement('Text1', implode(', ', $a['boq_codes']));
            }
            foreach ($preds[$key] ?? [] as $l) {
                if (!isset($uids[$l['pred']])) {
                    continue;
                }
                $w->startElement('PredecessorLink');
                $w->writeElement('PredecessorUID', (string) $uids[$l['pred']]);
                $w->writeElement('Type', (string) ['FF' => 0, 'FS' => 1, 'SF' => 2, 'SS' => 3][$l['type']] ?? '1');
                $w->writeElement('CrossProject', '0');
                $w->writeElement('LinkLag', (string) ((int) $l['lag_days'] * 4800));   // tenths of a minute, 8h days
                $w->writeElement('LagFormat', '7');
                $w->endElement();
            }
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        return $w->outputMemory();
    }

    // ---------------------------------------------------------------- Primavera P6 XML

    private static function p6xml(array $s): string
    {
        $w = self::xmlWriter();
        $w->startElement('APIBusinessObjects');
        $w->writeAttribute('xmlns', 'http://xmlns.oracle.com/Primavera/P6/V8.3/API/BusinessObjects');
        $w->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $w->startElement('Calendar');
        $w->writeElement('ObjectId', '1');
        $w->writeElement('Name', 'Sun-Thu 8h');
        $w->writeElement('Type', 'Global');
        $w->writeElement('HoursPerDay', '8');
        $w->writeElement('HoursPerWeek', '40');
        $w->endElement();

        $w->startElement('Project');
        $w->writeElement('ObjectId', '1');
        $w->writeElement('Id', self::shortId((string) $s['project']['name']));
        $w->writeElement('Name', (string) $s['project']['name']);
        $w->writeElement('PlannedStartDate', $s['project']['start'] . 'T08:00:00');
        $w->writeElement('ScheduledFinishDate', $s['project']['finish'] . 'T17:00:00');
        $w->writeElement('ActivityDefaultCalendarObjectId', '1');

        $wbsIds = self::wbsIds($s['activities'], 100);
        foreach ($wbsIds as $path => [$id, $parent, $name]) {
            $w->startElement('WBS');
            $w->writeElement('ObjectId', (string) $id);
            $w->writeElement('ProjectObjectId', '1');
            $w->writeElement('Code', 'W' . $id);
            $w->writeElement('Name', $name);
            if ($parent) {
                $w->writeElement('ParentObjectId', (string) $parent);
            }
            $w->endElement();
        }

        $ids = [];
        $n = 1000;
        foreach ($s['activities'] as $key => $a) {
            $ids[$key] = ++$n;
            $dur = self::duration($a);
            $w->startElement('Activity');
            $w->writeElement('ObjectId', (string) $ids[$key]);
            $w->writeElement('Id', (string) ($a['code'] ?: 'A' . $ids[$key]));
            $w->writeElement('Name', $a['name']);
            $w->writeElement('ProjectObjectId', '1');
            if ($a['wbs'] !== '' && isset($wbsIds[$a['wbs']])) {
                $w->writeElement('WBSObjectId', (string) $wbsIds[$a['wbs']][0]);
            }
            $w->writeElement('CalendarObjectId', '1');
            $w->writeElement('Type', $a['milestone'] ? 'Finish Milestone' : 'Task Dependent');
            $w->writeElement('PlannedStartDate', $a['start'] . 'T08:00:00');
            $w->writeElement('PlannedFinishDate', $a['finish'] . 'T17:00:00');
            $w->writeElement('PlannedDuration', (string) ($dur * self::HOURS_PER_DAY));
            $w->writeElement('PercentCompleteType', 'Physical');
            $w->writeElement('PhysicalPercentComplete', (string) (int) $a['percent']);
            $w->writeElement('PercentComplete', (string) round($a['percent'] / 100, 4));
            $w->writeElement('Status', $a['percent'] >= 100 ? 'Completed' : ($a['percent'] > 0 ? 'In Progress' : 'Not Started'));
            $w->endElement();
        }
        $r = 5000;
        foreach ($s['links'] as $l) {
            if (!isset($ids[$l['pred']], $ids[$l['succ']])) {
                continue;
            }
            $w->startElement('Relationship');
            $w->writeElement('ObjectId', (string) ++$r);
            $w->writeElement('PredecessorActivityObjectId', (string) $ids[$l['pred']]);
            $w->writeElement('SuccessorActivityObjectId', (string) $ids[$l['succ']]);
            $w->writeElement('PredecessorProjectObjectId', '1');
            $w->writeElement('SuccessorProjectObjectId', '1');
            $w->writeElement('Type', ['FS' => 'Finish to Start', 'SS' => 'Start to Start', 'FF' => 'Finish to Finish', 'SF' => 'Start to Finish'][$l['type']] ?? 'Finish to Start');
            $w->writeElement('Lag', (string) ((int) $l['lag_days'] * self::HOURS_PER_DAY));
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        return $w->outputMemory();
    }

    // ---------------------------------------------------------------- Primavera XER

    private static function xer(array $s): string
    {
        $out = [];
        $table = function (string $name, array $fields, array $rows) use (&$out) {
            $out[] = "%T\t" . $name;
            $out[] = "%F\t" . implode("\t", $fields);
            foreach ($rows as $r) {
                $out[] = "%R\t" . implode("\t", array_map(fn ($f) => str_replace(["\t", "\r", "\n"], ' ', (string) ($r[$f] ?? '')), $fields));
            }
        };
        $dt = fn (string $d, string $time) => $d . ' ' . $time;
        $out[] = "ERMHDR\t19.12\t" . date('Y-m-d') . "\tProject\tadmin\tadmin\tdbxDatabaseNoName\tProject Management\tSAR";

        $table('CURRTYPE', ['curr_id', 'decimal_digit_cnt', 'curr_symbol', 'decimal_symbol', 'digit_group_symbol', 'pos_curr_fmt_type', 'neg_curr_fmt_type', 'curr_type', 'curr_short_name', 'group_digit_cnt', 'base_exch_rate'],
            [['curr_id' => 1, 'decimal_digit_cnt' => 2, 'curr_symbol' => 'SAR', 'decimal_symbol' => '.', 'digit_group_symbol' => ',', 'pos_curr_fmt_type' => '#1.1', 'neg_curr_fmt_type' => '(#1.1)', 'curr_type' => 'Saudi Riyal', 'curr_short_name' => 'SAR', 'group_digit_cnt' => 3, 'base_exch_rate' => 1]]);
        $table('CALENDAR', ['clndr_id', 'default_flag', 'clndr_name', 'proj_id', 'base_clndr_id', 'last_chng_date', 'clndr_type', 'day_hr_cnt', 'week_hr_cnt', 'month_hr_cnt', 'year_hr_cnt', 'rsrc_private', 'clndr_data'],
            [['clndr_id' => 1, 'default_flag' => 'Y', 'clndr_name' => 'Sun-Thu 8h', 'base_clndr_id' => '', 'last_chng_date' => date('Y-m-d H:i'), 'clndr_type' => 'CA_Base',
                'day_hr_cnt' => 8, 'week_hr_cnt' => 40, 'month_hr_cnt' => 172, 'year_hr_cnt' => 2000, 'rsrc_private' => 'N',
                'clndr_data' => '(0||CalendarData()((0||DaysOfWeek()((0||1()((0||0(s|08:00|f|12:00)())(0||1(s|13:00|f|17:00)())))(0||2()((0||0(s|08:00|f|12:00)())(0||1(s|13:00|f|17:00)())))(0||3()((0||0(s|08:00|f|12:00)())(0||1(s|13:00|f|17:00)())))(0||4()((0||0(s|08:00|f|12:00)())(0||1(s|13:00|f|17:00)())))(0||5()((0||0(s|08:00|f|12:00)())(0||1(s|13:00|f|17:00)())))(0||6())(0||7())))))']]);
        $table('PROJECT', ['proj_id', 'proj_short_name', 'clndr_id', 'plan_start_date', 'plan_end_date', 'scd_end_date', 'last_recalc_date', 'def_duration_type', 'def_complete_pct_type', 'def_task_type', 'task_code_base', 'task_code_step', 'task_code_prefix', 'sum_base_proj_id', 'orig_proj_id', 'project_flag'],
            [['proj_id' => 1, 'proj_short_name' => self::shortId((string) $s['project']['name']), 'clndr_id' => 1, 'plan_start_date' => $dt($s['project']['start'], '08:00'),
                'plan_end_date' => $dt($s['project']['finish'], '17:00'), 'scd_end_date' => $dt($s['project']['finish'], '17:00'), 'last_recalc_date' => $dt($s['project']['start'], '08:00'),
                'def_duration_type' => 'DT_FixedDUR2', 'def_complete_pct_type' => 'CP_Phys', 'def_task_type' => 'TT_Task', 'task_code_base' => 1000, 'task_code_step' => 10, 'task_code_prefix' => 'A', 'project_flag' => 'Y']]);

        $wbsIds = self::wbsIds($s['activities'], 101);
        $wbsRows = [['wbs_id' => 100, 'proj_id' => 1, 'obs_id' => '', 'seq_num' => 0, 'proj_node_flag' => 'Y', 'status_code' => 'WS_Open', 'wbs_short_name' => self::shortId((string) $s['project']['name']), 'wbs_name' => (string) $s['project']['name'], 'parent_wbs_id' => '']];
        $seq = 0;
        foreach ($wbsIds as [$id, $parent, $name]) {
            $wbsRows[] = ['wbs_id' => $id, 'proj_id' => 1, 'seq_num' => ++$seq, 'proj_node_flag' => 'N', 'status_code' => 'WS_Open', 'wbs_short_name' => 'W' . $id, 'wbs_name' => $name, 'parent_wbs_id' => $parent ?: 100];
        }
        $table('PROJWBS', ['wbs_id', 'proj_id', 'obs_id', 'seq_num', 'proj_node_flag', 'status_code', 'wbs_short_name', 'wbs_name', 'parent_wbs_id'], $wbsRows);

        $ids = [];
        $rows = [];
        $n = 1000;
        foreach ($s['activities'] as $key => $a) {
            $ids[$key] = ++$n;
            $hours = self::duration($a) * self::HOURS_PER_DAY;
            $done = $a['percent'] >= 100;
            $started = $a['percent'] > 0;
            $remaining = $done ? 0 : round($hours * (100 - $a['percent']) / 100, 1);
            $rows[] = [
                'task_id' => $ids[$key], 'proj_id' => 1, 'wbs_id' => $a['wbs'] !== '' && isset($wbsIds[$a['wbs']]) ? $wbsIds[$a['wbs']][0] : 100, 'clndr_id' => 1,
                'phys_complete_pct' => (int) $a['percent'], 'complete_pct_type' => 'CP_Phys',
                'task_type' => $a['milestone'] ? 'TT_FinMile' : 'TT_Task', 'duration_type' => 'DT_FixedDUR2',
                'status_code' => $done ? 'TK_Complete' : ($started ? 'TK_Active' : 'TK_NotStart'),
                'task_code' => (string) ($a['code'] ?: 'A' . $ids[$key]), 'task_name' => $a['name'],
                'target_drtn_hr_cnt' => $hours, 'remain_drtn_hr_cnt' => $remaining,
                'act_start_date' => $started ? $dt($a['start'], '08:00') : '', 'act_end_date' => $done ? $dt($a['finish'], '17:00') : '',
                'early_start_date' => $dt($a['start'], '08:00'), 'early_end_date' => $dt($a['finish'], '17:00'),
                'target_start_date' => $dt($a['start'], '08:00'), 'target_end_date' => $dt($a['finish'], '17:00'),
                'restart_date' => $dt($a['start'], '08:00'), 'reend_date' => $dt($a['finish'], '17:00'),
            ];
        }
        $table('TASK', ['task_id', 'proj_id', 'wbs_id', 'clndr_id', 'phys_complete_pct', 'complete_pct_type', 'task_type', 'duration_type', 'status_code', 'task_code', 'task_name',
            'target_drtn_hr_cnt', 'remain_drtn_hr_cnt', 'act_start_date', 'act_end_date', 'early_start_date', 'early_end_date', 'target_start_date', 'target_end_date', 'restart_date', 'reend_date'], $rows);

        $preds = [];
        $r = 5000;
        foreach ($s['links'] as $l) {
            if (isset($ids[$l['pred']], $ids[$l['succ']])) {
                $preds[] = ['task_pred_id' => ++$r, 'task_id' => $ids[$l['succ']], 'pred_task_id' => $ids[$l['pred']], 'proj_id' => 1, 'pred_proj_id' => 1,
                    'pred_type' => 'PR_' . $l['type'], 'lag_hr_cnt' => (int) $l['lag_days'] * self::HOURS_PER_DAY];
            }
        }
        $table('TASKPRED', ['task_pred_id', 'task_id', 'pred_task_id', 'proj_id', 'pred_proj_id', 'pred_type', 'lag_hr_cnt'], $preds);
        $out[] = '%E';

        return implode("\r\n", $out) . "\r\n";
    }

    // ---------------------------------------------------------------- helpers

    /** WBS paths "A / B / C" → [path => [id, parent id, own name]]. */
    private static function wbsIds(array $activities, int $first): array
    {
        $ids = [];
        $next = $first;
        foreach ($activities as $a) {
            $parts = $a['wbs'] !== '' ? explode(' / ', $a['wbs']) : [];
            $path = '';
            $parent = null;
            foreach ($parts as $name) {
                $path = $path === '' ? $name : $path . ' / ' . $name;
                if (!isset($ids[$path])) {
                    $ids[$path] = [$next++, $parent, $name];
                }
                $parent = $ids[$path][0];
            }
        }

        return $ids;
    }

    private static function shortId(string $name): string
    {
        $id = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $name));

        return trim(substr($id, 0, 20), '-') ?: 'PRJ-' . date('Ymd');
    }

    private static function xmlWriter(): \XMLWriter
    {
        $w = new \XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8', 'yes');

        return $w;
    }
}
