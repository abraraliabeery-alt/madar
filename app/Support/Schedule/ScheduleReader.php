<?php

namespace App\Support\Schedule;

/**
 * Reads MS Project XML (MSPDI), Primavera XER and Primavera P6 XML into one plain shape:
 *
 *   ['format' => 'mspdi'|'xer'|'p6xml', 'project' => ['name' => ?, 'start' => ?Y-m-d, 'finish' => ?Y-m-d],
 *    'activities' => [key => ['key', 'code', 'name', 'wbs', 'start', 'finish', 'duration_days',
 *                             'percent', 'milestone', 'boq_codes' => []]],
 *    'links' => [['pred' => key, 'succ' => key, 'type' => FS|SS|FF|SF, 'lag_days' => int]],
 *    'warnings' => []]
 *
 * Summary / WBS rows become the "wbs" path of their activities, not activities themselves.
 */
final class ScheduleReader
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    private const HOURS_PER_DAY = 8;

    public static function detect(string $content): ?string
    {
        $head = ltrim(substr($content, 0, 4000), "\xEF\xBB\xBF \r\n\t");
        if (str_starts_with($head, 'ERMHDR')) {
            return 'xer';
        }
        if (str_starts_with($head, '<')) {
            if (str_contains($head, 'schemas.microsoft.com/project') || preg_match('/<Project[\s>]/', $head) && str_contains($content, '<Tasks>')) {
                return 'mspdi';
            }
            if (str_contains($head, 'APIBusinessObjects') || str_contains($head, 'Primavera')) {
                return 'p6xml';
            }
        }

        return null;
    }

    public static function read(string $content, ?string $encoding = null): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new ScheduleException(__('الملف أكبر من الحد المسموح (20 ميجا).'));
        }
        $format = self::detect($content);

        return match ($format) {
            'mspdi' => self::mspdi($content),
            'xer' => self::xer($content, $encoding),
            'p6xml' => self::p6xml($content),
            default => throw new ScheduleException(__('صيغة الملف غير معروفة. المدعوم: MS Project XML، وPrimavera XER، وPrimavera P6 XML.')),
        };
    }

    // ---------------------------------------------------------------- MS Project XML

    private static function mspdi(string $content): array
    {
        $x = self::xml($content);
        $warnings = [];
        $project = ['name' => self::t($x, '/*[local-name()="Project"]/*[local-name()="Name"]') ?: self::t($x, '/*[local-name()="Project"]/*[local-name()="Title"]'),
            'start' => self::date(self::t($x, '/*[local-name()="Project"]/*[local-name()="StartDate"]')),
            'finish' => self::date(self::t($x, '/*[local-name()="Project"]/*[local-name()="FinishDate"]'))];

        $activities = [];
        $links = [];
        $outline = [];   // level => summary name
        foreach ($x->xpath('//*[local-name()="Tasks"]/*[local-name()="Task"]') as $task) {
            $f = fn ($n) => self::child($task, $n);
            $uid = $f('UID');
            $level = (int) ($f('OutlineLevel') ?? 1);
            if ($uid === null || $uid === '0' || $f('IsNull') === '1') {
                continue;   // UID 0 is the project summary row
            }
            $name = trim((string) $f('Name'));
            if ($f('Summary') === '1') {
                $outline[$level] = $name;
                foreach (array_keys($outline) as $l) {
                    if ($l > $level) {
                        unset($outline[$l]);
                    }
                }
                continue;
            }
            $wbs = implode(' / ', array_filter(array_intersect_key($outline, array_flip(range(1, max(1, $level - 1))))));
            $start = self::date($f('Start'));
            $finish = self::date($f('Finish'));
            $activities[$uid] = [
                'key' => $uid,
                'code' => $f('WBS') ?: $f('ID'),
                'name' => $name !== '' ? $name : ('Task ' . $uid),
                'wbs' => $wbs,
                'start' => $start,
                'finish' => $finish,
                'duration_days' => self::isoDurationDays($f('Duration')),
                'percent' => self::pct($f('PercentComplete')),
                'milestone' => $f('Milestone') === '1',
                'boq_codes' => self::codes($f('Text1')),
            ];
            foreach ($task->xpath('./*[local-name()="PredecessorLink"]') as $l) {
                $type = ['0' => 'FF', '1' => 'FS', '2' => 'SF', '3' => 'SS'][(string) self::child($l, 'Type')] ?? 'FS';
                // LinkLag is in tenths of a minute; format 7/8 = elapsed days, otherwise working time (8h day)
                $lag = (float) (self::child($l, 'LinkLag') ?? 0);
                $fmt = (int) (self::child($l, 'LagFormat') ?? 7);
                $minutes = $lag / 10;
                $days = in_array($fmt, [8, 20], true) ? $minutes / 1440 : $minutes / (60 * self::HOURS_PER_DAY);
                $links[] = ['pred' => (string) self::child($l, 'PredecessorUID'), 'succ' => $uid, 'type' => $type, 'lag_days' => (int) round($days)];
            }
        }

        return self::finish('mspdi', $project, $activities, $links, $warnings);
    }

    // ---------------------------------------------------------------- Primavera XER

    private static function xer(string $content, ?string $encoding): array
    {
        $content = self::toUtf8($content, $encoding);
        $tables = [];
        $current = null;
        $fields = [];
        foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
            $cols = explode("\t", $line);
            switch ($cols[0]) {
                case '%T':
                    $current = trim($cols[1] ?? '');
                    $tables[$current] = [];
                    break;
                case '%F':
                    $fields = array_map('trim', array_slice($cols, 1));
                    break;
                case '%R':
                    if ($current !== null) {
                        $vals = array_slice($cols, 1);
                        $tables[$current][] = array_combine($fields, array_pad(array_slice($vals, 0, count($fields)), count($fields), ''));
                    }
                    break;
            }
        }
        if (empty($tables['TASK'])) {
            throw new ScheduleException(__('ملف XER لا يحتوي على أنشطة (جدول TASK).'));
        }
        $warnings = [];
        $projects = $tables['PROJECT'] ?? [];
        if (count($projects) > 1) {
            $warnings[] = __('الملف فيه :n مشاريع؛ استوردت مشروعه الأول فقط.', ['n' => count($projects)]);
        }
        $projId = $projects[0]['proj_id'] ?? ($tables['TASK'][0]['proj_id'] ?? null);
        $project = ['name' => $projects[0]['proj_short_name'] ?? null, 'start' => self::date($projects[0]['plan_start_date'] ?? null), 'finish' => self::date($projects[0]['scd_end_date'] ?? ($projects[0]['plan_end_date'] ?? null))];

        $wbs = [];
        foreach ($tables['PROJWBS'] ?? [] as $w) {
            if ($projId === null || $w['proj_id'] === $projId) {
                $wbs[$w['wbs_id']] = $w;
            }
        }
        $wbsPath = function (?string $id) use ($wbs) {
            $names = [];
            for ($i = 0; $id && isset($wbs[$id]) && $i < 20; $i++) {
                if (($wbs[$id]['proj_node_flag'] ?? 'N') === 'Y') {
                    break;   // the project's own root node
                }
                array_unshift($names, $wbs[$id]['wbs_name'] ?: $wbs[$id]['wbs_short_name']);
                $id = $wbs[$id]['parent_wbs_id'] ?? null;
            }

            return implode(' / ', array_filter($names));
        };

        $activities = [];
        foreach ($tables['TASK'] as $t) {
            if ($projId !== null && ($t['proj_id'] ?? null) !== $projId) {
                continue;
            }
            if (in_array($t['task_type'] ?? '', ['TT_WBS', 'TT_LOE'], true)) {
                continue;
            }
            $start = self::date($t['act_start_date'] ?: ($t['target_start_date'] ?: ($t['early_start_date'] ?? '')));
            $finish = self::date($t['act_end_date'] ?: ($t['target_end_date'] ?: ($t['early_end_date'] ?? '')));
            $pct = ($t['complete_pct_type'] ?? '') === 'CP_Phys' || !isset($t['complete_pct']) ? ($t['phys_complete_pct'] ?? 0) : ($t['complete_pct'] ?? 0);
            if (($t['status_code'] ?? '') === 'TK_Complete') {
                $pct = 100;
            }
            $activities[$t['task_id']] = [
                'key' => $t['task_id'],
                'code' => $t['task_code'] ?? null,
                'name' => trim($t['task_name'] ?? '') ?: ($t['task_code'] ?? $t['task_id']),
                'wbs' => $wbsPath($t['wbs_id'] ?? null),
                'start' => $start,
                'finish' => $finish,
                'duration_days' => isset($t['target_drtn_hr_cnt']) && $t['target_drtn_hr_cnt'] !== '' ? round((float) $t['target_drtn_hr_cnt'] / self::HOURS_PER_DAY, 2) : null,
                'percent' => self::pct($pct),
                'milestone' => in_array($t['task_type'] ?? '', ['TT_Mile', 'TT_FinMile'], true),
                'boq_codes' => [],
            ];
        }
        $links = [];
        foreach ($tables['TASKPRED'] ?? [] as $p) {
            $links[] = ['pred' => $p['pred_task_id'], 'succ' => $p['task_id'], 'type' => substr($p['pred_type'] ?? 'PR_FS', 3, 2) ?: 'FS',
                'lag_days' => (int) round((float) ($p['lag_hr_cnt'] ?? 0) / self::HOURS_PER_DAY)];
        }

        return self::finish('xer', $project, $activities, $links, $warnings);
    }

    // ---------------------------------------------------------------- Primavera P6 XML

    private static function p6xml(string $content): array
    {
        $x = self::xml($content);
        $warnings = [];
        $projects = $x->xpath('//*[local-name()="Project"]');
        if (count($projects) > 1) {
            $warnings[] = __('الملف فيه :n مشاريع؛ استوردت مشروعه الأول فقط.', ['n' => count($projects)]);
        }
        $p = $projects[0] ?? $x;
        $project = ['name' => self::child($p, 'Name') ?? self::child($p, 'Id'), 'start' => self::date(self::child($p, 'PlannedStartDate')), 'finish' => self::date(self::child($p, 'ScheduledFinishDate') ?? self::child($p, 'MustFinishByDate'))];

        $wbs = [];
        foreach ($p->xpath('.//*[local-name()="WBS"]') as $w) {
            $wbs[(string) self::child($w, 'ObjectId')] = ['name' => self::child($w, 'Name') ?? self::child($w, 'Code'), 'parent' => self::child($w, 'ParentObjectId')];
        }
        $wbsPath = function (?string $id) use ($wbs) {
            $names = [];
            for ($i = 0; $id && isset($wbs[$id]) && $i < 20; $i++) {
                array_unshift($names, $wbs[$id]['name']);
                $id = $wbs[$id]['parent'];
            }

            return implode(' / ', array_filter($names));
        };

        $rows = $p->xpath('.//*[local-name()="Activity"]');
        // PercentComplete is a fraction (0–1) in P6 XML; some tools write 0–100
        $scale = 100;
        foreach ($rows as $a) {
            if ((float) (self::child($a, 'PercentComplete') ?? 0) > 1) {
                $scale = 1;
                break;
            }
        }
        $activities = [];
        foreach ($rows as $a) {
            $type = (string) self::child($a, 'Type');
            if (in_array($type, ['WBS Summary', 'Level of Effort'], true)) {
                continue;
            }
            $id = (string) self::child($a, 'ObjectId');
            $activities[$id] = [
                'key' => $id,
                'code' => self::child($a, 'Id'),
                'name' => trim((string) self::child($a, 'Name')) ?: (string) self::child($a, 'Id'),
                'wbs' => $wbsPath(self::child($a, 'WBSObjectId')),
                'start' => self::date(self::child($a, 'ActualStartDate') ?? self::child($a, 'PlannedStartDate') ?? self::child($a, 'StartDate')),
                'finish' => self::date(self::child($a, 'ActualFinishDate') ?? self::child($a, 'PlannedFinishDate') ?? self::child($a, 'FinishDate')),
                'duration_days' => self::child($a, 'PlannedDuration') !== null ? round((float) self::child($a, 'PlannedDuration') / self::HOURS_PER_DAY, 2) : null,
                'percent' => self::pct((float) (self::child($a, 'PercentComplete') ?? 0) * $scale),
                'milestone' => in_array($type, ['Start Milestone', 'Finish Milestone'], true),
                'boq_codes' => [],
            ];
        }
        $links = [];
        foreach ($x->xpath('//*[local-name()="Relationship"]') as $r) {
            $t = (string) self::child($r, 'Type');
            $links[] = [
                'pred' => (string) self::child($r, 'PredecessorActivityObjectId'),
                'succ' => (string) self::child($r, 'SuccessorActivityObjectId'),
                'type' => ['Finish to Start' => 'FS', 'Start to Start' => 'SS', 'Finish to Finish' => 'FF', 'Start to Finish' => 'SF'][$t] ?? 'FS',
                'lag_days' => (int) round((float) (self::child($r, 'Lag') ?? 0) / self::HOURS_PER_DAY),
            ];
        }

        return self::finish('p6xml', $project, $activities, $links, $warnings);
    }

    // ---------------------------------------------------------------- helpers

    private static function finish(string $format, array $project, array $activities, array $links, array $warnings): array
    {
        $links = array_values(array_filter($links, fn ($l) => isset($activities[$l['pred']], $activities[$l['succ']]) && $l['pred'] !== $l['succ']));
        foreach ($activities as $k => $a) {
            if (!$a['start'] || !$a['finish']) {
                $warnings[] = __('النشاط «:n» بلا تواريخ؛ لن يستورد.', ['n' => $a['name']]);
                unset($activities[$k]);
            } elseif ($a['finish'] < $a['start']) {
                $activities[$k]['finish'] = $a['start'];
            }
        }
        if (!$activities) {
            throw new ScheduleException(__('لم أجد أنشطة بتواريخ في الملف.'));
        }
        $odd = count(array_filter($links, fn ($l) => in_array($l['type'], ['FF', 'SF'], true)));
        if ($odd) {
            $warnings[] = __(':n علاقة من نوع FF/SF؛ الجدول هنا يدعم FS وSS فقط، فتحفظ FS مع حفظ نوعها الأصلي للتصدير.', ['n' => $odd]);
        }

        return ['format' => $format, 'project' => $project, 'activities' => $activities, 'links' => $links, 'warnings' => $warnings];
    }

    private static function xml(string $content): \SimpleXMLElement
    {
        if (preg_match('/<!DOCTYPE/i', substr($content, 0, 2000))) {
            throw new ScheduleException(__('ملف XML غير مقبول (يحتوي DOCTYPE).'));   // no external entities, no entity expansion
        }
        $prev = libxml_use_internal_errors(true);
        $x = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_use_internal_errors($prev);
        if ($x === false) {
            throw new ScheduleException(__('ملف XML تالف أو غير مكتمل.'));
        }

        return $x;
    }

    private static function child(\SimpleXMLElement $el, string $name): ?string
    {
        $r = $el->xpath('./*[local-name()="' . $name . '"]');

        return $r ? trim((string) $r[0]) : null;
    }

    private static function t(\SimpleXMLElement $x, string $path): ?string
    {
        $r = $x->xpath($path);

        return $r ? trim((string) $r[0]) : null;
    }

    private static function date(?string $v): ?string
    {
        if (!$v || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($v), $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    private static function isoDurationDays(?string $v): ?float
    {
        if (!$v || !preg_match('/^P(?:(\d+)D)?T?(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?/', $v, $m)) {
            return null;
        }

        return round(((float) ($m[1] ?? 0) * self::HOURS_PER_DAY + (float) ($m[2] ?? 0) + (float) ($m[3] ?? 0) / 60) / self::HOURS_PER_DAY, 2);
    }

    private static function pct($v): int
    {
        return (int) max(0, min(100, round((float) $v)));
    }

    private static function codes(?string $v): array
    {
        return $v ? array_values(array_filter(array_map('trim', preg_split('/[,;،]+/u', $v)))) : [];
    }

    private static function toUtf8(string $s, ?string $encoding): string
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if ($encoding && !in_array(strtoupper($encoding), ['AUTO', 'UTF-8'], true)) {
            return (string) iconv(str_replace('WINDOWS-', 'CP', strtoupper($encoding)), 'UTF-8//IGNORE', $s);
        }

        // P6 writes XER in the Windows code page; Arabic installs use CP1256 (mbstring lacks it, iconv has it)
        return mb_check_encoding($s, 'UTF-8') ? $s : (string) iconv('CP1256', 'UTF-8//IGNORE', $s);
    }
}
