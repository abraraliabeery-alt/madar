<?php

namespace App\Support;

use App\Models\Attribute;
use App\Models\Product;
use App\Models\ReUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A project's tree (the project and every node under it, in its own company) with totals per node:
 *  - sellable: units under the node (nodes at a sellable level, the node itself included);
 *  - area: the finest measured area — a node's area is the sum of its children's when they carry areas, else its own
 *    (so a building with measured apartments is never counted twice);
 *  - sold / reserved / available: from the units' finance rows.
 */
class ProjectTree
{
    /** The project and all its descendants (same facility), with translations and levels. */
    public static function nodes(Product $root): Collection
    {
        $all = collect([$root->loadMissing(['translations', 'level.translations'])]);
        $queue = [$root->id];
        $seen = [$root->id => true];
        while ($queue) {
            $level = Product::where('facility_id', $root->facility_id)->whereIn('parent_id', $queue)
                ->with(['translations', 'level.translations'])->orderBy('id')->get()
                ->reject(fn ($p) => isset($seen[$p->id]));
            foreach ($level as $p) {
                $seen[$p->id] = true;
            }
            $all = $all->concat($level);
            $queue = $level->pluck('id')->all();
        }

        return $all->keyBy('id');
    }

    /** @return array{nodes: Collection, children: Collection, totals: array<int, array>} */
    public static function build(Product $root): array
    {
        $nodes = self::nodes($root);
        $children = $nodes->except($root->id)->groupBy('parent_id');
        $area = self::ownAreas($nodes);
        $units = ReUnit::whereIn('unit_product_id', $nodes->keys())->pluck('status', 'unit_product_id');

        $totals = [];
        $walk = function (Product $node) use (&$walk, &$totals, $children, $area, $units) {
            $t = ['sellable' => 0, 'area' => 0.0, 'sold' => 0, 'reserved' => 0, 'available' => 0, 'descendants' => 0];
            $childArea = 0.0;
            foreach ($children[$node->id] ?? [] as $child) {
                $c = $walk($child);
                foreach (['sellable', 'sold', 'reserved', 'available'] as $k) {
                    $t[$k] += $c[$k];
                }
                $t['descendants'] += 1 + $c['descendants'];
                $childArea += $c['area'];
            }
            $isUnit = (bool) ($node->level?->is_sellable) || isset($units[$node->id]);
            if ($isUnit) {
                $t['sellable']++;
                $status = $units[$node->id] ?? 'available';
                in_array($status, ['sold', 'handed_over'], true) ? $t['sold']++ : ($status === 'reserved' ? $t['reserved']++ : $t['available']++);
            }
            $t['area'] = $childArea > 0 ? $childArea : (float) ($area[$node->id] ?? 0);

            return $totals[$node->id] = $t;
        };
        $walk($root);

        return ['nodes' => $nodes, 'children' => $children, 'totals' => $totals];
    }

    /** Each node's own area (nodes at a level with an area): from the level's chosen field, else the field keyed "area". */
    private static function ownAreas(Collection $nodes): array
    {
        $withArea = $nodes->filter(fn ($n) => $n->level?->has_area);
        if ($withArea->isEmpty()) {
            return [];
        }
        $facilityId = (int) $nodes->first()->facility_id;
        $byKey = Attribute::visibleTo($facilityId)->where('key', 'area')->pluck('id')->all();
        $out = [];
        foreach ($withArea->groupBy('level_id') as $levelNodes) {
            $level = $levelNodes->first()->level;
            $ids = $level->area_attribute_id ? [$level->area_attribute_id] : $byKey;
            if (!$ids) {
                continue;
            }
            $rows = DB::table('attribute_values')->where('entity_type', ProductAttributes::ENTITY)->whereIn('attribute_id', $ids)
                ->whereIn('entity_id', $levelNodes->pluck('id'))->whereNotNull('value_number')->get(['entity_id', 'value_number']);
            foreach ($rows as $r) {
                $out[$r->entity_id] = max((float) ($out[$r->entity_id] ?? 0), (float) $r->value_number);
            }
        }

        return $out;
    }

    /** Breadcrumb of a node up to (and including) the project: [Product, ...] top first. */
    public static function breadcrumb(Product $node, Product $root): Collection
    {
        if ($node->id === $root->id) {
            return collect([$root]);
        }
        $chain = $node->ancestors()->push($node)->values();
        $at = $chain->search(fn ($p) => $p->id === $root->id);

        return $at === false ? collect([$root, $node]) : $chain->slice($at)->values();
    }

    /** True when $node is the project or one of its descendants. */
    public static function contains(Product $root, Product $node): bool
    {
        return $node->id === $root->id || ((int) $node->facility_id === (int) $root->facility_id && in_array($node->id, $root->descendantIds(), true));
    }

    /**
     * Where new units may go: the project and every node under it that may hold a sellable level (or any node, when the
     * company's tree has no sellable level yet). value => "path (level)".
     */
    public static function placementsForUnits(Product $root, ?Collection $nodes = null): array
    {
        $nodes ??= self::nodes($root);
        $out = [];
        $paths = [];
        // nodes() visits parents first, so a path never requires another database walk.
        foreach ($nodes as $node) {
            $paths[$node->id] = (isset($paths[$node->parent_id]) ? $paths[$node->parent_id] . ' / ' : '')
                . ($node->title ?: ('#' . $node->id));
            if ($node->level?->is_sellable) {
                continue;
            }
            $levels = NodeLevels::childLevelsOf($node);
            if ($levels->isNotEmpty() && !$levels->contains('is_sellable', true)) {
                continue;
            }
            $path = $paths[$node->id];
            $out[$node->id] = $path . ($node->level ? ' (' . $node->level->getTranslatedName() . ')' : '');
        }

        return $out;
    }
}
