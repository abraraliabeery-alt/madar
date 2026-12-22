<?php

namespace App\Support\Schedule;

use App\Models\PhaseBoqItem;
use App\Models\PhaseDependency;
use App\Models\Product;
use App\Models\ProjectPhase;
use Illuminate\Support\Facades\DB;

/** Builds a project's schedule for export, and applies an imported one after the user's mapping. */
final class ProjectSchedule
{
    /** The project's phases as the writer's shape (phases in display order). */
    public static function forExport(Product $project): array
    {
        $phases = ProjectPhase::where('product_id', $project->id)->with('translations')->orderBy('sort')->orderBy('start_date')->get()
            ->filter(fn ($p) => $p->start_date && $p->end_date);
        $links = DB::table('project_schedule_links')->whereIn('phase_id', $phases->pluck('id'))->get()->keyBy('phase_id');
        $boq = DB::table('phase_boq_items as pb')->join('boq_items as b', 'b.id', '=', 'pb.boq_item_id')
            ->whereIn('pb.phase_id', $phases->pluck('id'))->whereNotNull('b.code')->get(['pb.phase_id', 'b.code'])->groupBy('phase_id');

        $activities = [];
        foreach ($phases as $p) {
            $l = $links->get($p->id);
            $activities[$p->id] = [
                'key' => $p->id,
                'code' => $l->external_code ?? null,
                'name' => $p->tr('name') ?: ('Phase ' . $p->id),
                'wbs' => (string) ($l->wbs ?? ''),
                'start' => $p->start_date->toDateString(),
                'finish' => $p->end_date->toDateString(),
                'duration_days' => null,
                'percent' => (int) $p->progress,
                'milestone' => (bool) ($l->milestone ?? false),
                'boq_codes' => ($boq[$p->id] ?? collect())->pluck('code')->all(),
            ];
        }
        $out = [];
        foreach (PhaseDependency::whereIn('phase_id', $phases->pluck('id'))->whereIn('predecessor_id', $phases->pluck('id'))->get() as $d) {
            $orig = json_decode((string) ($links->get($d->phase_id)->link_types ?? ''), true) ?: [];
            $predKey = $links->get($d->predecessor_id)->external_key ?? null;
            $out[] = ['pred' => $d->predecessor_id, 'succ' => $d->phase_id, 'type' => ($predKey && isset($orig[$predKey])) ? $orig[$predKey] : $d->type, 'lag_days' => (int) $d->lag_days];
        }

        return [
            'project' => [
                'name' => $project->title ?: ('Project ' . $project->id),
                'start' => $phases->min('start_date')?->toDateString() ?? now()->toDateString(),
                'finish' => $phases->max('end_date')?->toDateString() ?? now()->toDateString(),
            ],
            'activities' => $activities,
            'links' => $out,
        ];
    }

    /**
     * Suggested mapping per activity: the phase it was imported into before (same source id),
     * else an existing phase with the same name, else "new".
     */
    public static function suggestMapping(Product $project, array $parsed): array
    {
        $linked = DB::table('project_schedule_links')->where('product_id', $project->id)->where('source', $parsed['format'])->pluck('phase_id', 'external_key');
        $byName = [];
        foreach (ProjectPhase::where('product_id', $project->id)->with('translations')->get() as $p) {
            foreach ($p->translations as $t) {
                $byName[mb_strtolower(trim($t->name))] ??= $p->id;
            }
        }
        $map = [];
        foreach ($parsed['activities'] as $key => $a) {
            $map[$key] = (string) ($linked[(string) $key] ?? $byName[mb_strtolower(trim($a['name']))] ?? 'new');
        }

        return $map;
    }

    /**
     * Applies the import: $mapping[key] = 'new' | 'skip' | <phase id of this project>.
     * All or nothing. Returns counts.
     */
    public static function apply(Product $project, array $parsed, array $mapping, bool $linkBoq = true): array
    {
        $own = ProjectPhase::where('product_id', $project->id)->pluck('id')->map(fn ($id) => (string) $id)->flip();
        $locale = app()->getLocale();
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'links' => 0, 'boq' => 0];

        return DB::transaction(function () use ($project, $parsed, $mapping, $linkBoq, $own, $locale, &$stats) {
            $phaseOf = [];
            $sort = (int) ProjectPhase::where('product_id', $project->id)->max('sort');
            $used = [];
            foreach ($parsed['activities'] as $key => $a) {
                $target = (string) ($mapping[$key] ?? 'new');
                if ($target === 'skip') {
                    $stats['skipped']++;
                    continue;
                }
                $days = max(1, ScheduleWriter::workingDays($a['start'], $a['finish']));
                if ($target !== 'new') {
                    if (!isset($own[$target]) || isset($used[$target])) {
                        throw new ScheduleException(__('ربط غير صالح للنشاط «:n».', ['n' => $a['name']]));
                    }
                    $used[$target] = true;
                    $phase = ProjectPhase::findOrFail((int) $target);
                    $phase->update(['start_date' => $a['start'], 'end_date' => $a['finish'], 'progress' => $a['percent']]);
                    $stats['updated']++;
                } else {
                    $phase = ProjectPhase::create([
                        'facility_id' => $project->facility_id, 'product_id' => $project->id,
                        'start_date' => $a['start'], 'end_date' => $a['finish'], 'progress' => $a['percent'],
                        'weight' => min(100, $days), 'sort' => ++$sort,
                    ]);
                    $stats['created']++;
                }
                $phase->translations()->updateOrCreate(['locale' => $locale], ['name' => mb_substr($a['name'], 0, 255)]);
                DB::table('project_schedule_links')->updateOrInsert(['phase_id' => $phase->id], [
                    'facility_id' => $project->facility_id, 'product_id' => $project->id, 'source' => $parsed['format'],
                    'external_key' => mb_substr((string) $key, 0, 64), 'external_code' => $a['code'] !== null ? mb_substr((string) $a['code'], 0, 64) : null,
                    'wbs' => $a['wbs'] !== '' ? mb_substr($a['wbs'], 0, 500) : null, 'milestone' => $a['milestone'], 'link_types' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $phaseOf[$key] = $phase->id;
            }

            // logic links between imported phases replace their previous links
            PhaseDependency::whereIn('phase_id', array_values($phaseOf))->delete();
            $oddTypes = [];
            foreach ($parsed['links'] as $l) {
                if (!isset($phaseOf[$l['pred']], $phaseOf[$l['succ']])) {
                    continue;
                }
                $type = in_array($l['type'], ['FS', 'SS'], true) ? $l['type'] : 'FS';
                if ($type !== $l['type']) {
                    $oddTypes[$phaseOf[$l['succ']]][(string) $l['pred']] = $l['type'];
                }
                PhaseDependency::updateOrCreate(
                    ['phase_id' => $phaseOf[$l['succ']], 'predecessor_id' => $phaseOf[$l['pred']]],
                    ['type' => $type, 'lag_days' => max(-365, min(365, (int) $l['lag_days']))]
                );
                $stats['links']++;
            }
            foreach ($oddTypes as $phaseId => $types) {
                DB::table('project_schedule_links')->where('phase_id', $phaseId)->update(['link_types' => json_encode($types)]);
            }

            if ($linkBoq) {
                $boq = DB::table('boq_items')->where('product_id', $project->id)->whereNotNull('code')->pluck('id', 'code');
                foreach ($parsed['activities'] as $key => $a) {
                    foreach ($a['boq_codes'] as $code) {
                        if (isset($phaseOf[$key], $boq[$code])) {
                            PhaseBoqItem::firstOrCreate(['phase_id' => $phaseOf[$key], 'boq_item_id' => $boq[$code]]);
                            $stats['boq']++;
                        }
                    }
                }
            }

            return $stats;
        });
    }
}
