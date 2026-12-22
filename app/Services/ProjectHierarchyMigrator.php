<?php

namespace App\Services;

use App\Models\Facility;
use App\Models\Product;
use App\Models\ReProject;
use App\Models\ReUnit;
use App\Support\NodeLevels;
use Illuminate\Support\Facades\DB;

/**
 * Brings data from before company-defined levels into the project tree (safe to run again):
 *  - every facility gets its default levels (template by activity) when it has none;
 *  - top-level products take the facility's project level (they were projects already);
 *  - development units take a sellable level;
 *  - the old text field "building" of development units becomes a real node between the project and its units,
 *    and the units move under it. The unit keeps its title, sale, costs and finance rows.
 */
class ProjectHierarchyMigrator
{
    /** @return array{facilities:int, projects:int, units:int, groups:int, moved:int} */
    public function run(?int $facilityId = null): array
    {
        $out = ['facilities' => 0, 'projects' => 0, 'units' => 0, 'groups' => 0, 'moved' => 0];
        $ids = $facilityId ? [$facilityId] : Facility::query()->pluck('id')->all();
        foreach ($ids as $id) {
            $r = $this->facility((int) $id);
            foreach ($r as $k => $v) {
                $out[$k] += $v;
            }
        }

        return $out;
    }

    public function facility(int $facilityId): array
    {
        $out = ['facilities' => 0, 'projects' => 0, 'units' => 0, 'groups' => 0, 'moved' => 0];
        $had = \App\Models\NodeLevel::forFacility($facilityId)->exists();
        NodeLevels::ensureFor($facilityId);
        $out['facilities'] += $had ? 0 : 1;

        $projectLevel = NodeLevels::projectLevel($facilityId);
        if ($projectLevel) {
            $out['projects'] = Product::withTrashed()->where('facility_id', $facilityId)->whereNull('parent_id')->whereNull('level_id')
                ->update(['level_id' => $projectLevel->id]);
        }

        foreach (ReProject::where('facility_id', $facilityId)->with('product')->get() as $project) {
            $root = $project->product;
            if (!$root) {
                continue;
            }
            $unitIds = ReUnit::where('product_id', $root->id)->pluck('unit_product_id');
            $unitLevel = NodeLevels::unitLevelUnder($root);
            if ($unitLevel) {
                $out['units'] += Product::withTrashed()->whereIn('id', $unitIds)->where('facility_id', $facilityId)->whereNull('level_id')
                    ->update(['level_id' => $unitLevel->id]);
            }
            [$groups, $moved] = $this->buildingGroups($root, $unitIds->all());
            $out['groups'] += $groups;
            $out['moved'] += $moved;
        }

        return $out;
    }

    /** Units directly under the project whose old "building" text is filled move under a node of that name. */
    private function buildingGroups(Product $root, array $unitIds): array
    {
        if (!$unitIds) {
            return [0, 0];
        }
        $buildingAttributeIds = DB::table('attributes')->where('key', 'building')->where('entity_type', 'product')
            ->where(fn ($q) => $q->whereNull('facility_id')->orWhere('facility_id', $root->facility_id))->pluck('id');
        if ($buildingAttributeIds->isEmpty()) {
            return [0, 0];
        }
        $rows = DB::table('attribute_values')->where('entity_type', 'product')->whereIn('attribute_id', $buildingAttributeIds)
            ->whereIn('entity_id', Product::where('parent_id', $root->id)->whereIn('id', $unitIds)->pluck('id'))
            ->get(['id', 'entity_id', 'value_text', 'value_number']);
        $groups = 0;
        $moved = 0;
        foreach ($rows->groupBy(fn ($r) => trim((string) ($r->value_text ?? \App\Support\ProductAttributes::number($r->value_number)))) as $title => $values) {
            if ($title === '') {
                continue;
            }
            DB::transaction(function () use ($root, $title, $values, &$groups, &$moved) {
                $level = NodeLevels::intermediateLevel((int) $root->facility_id);
                $before = Product::where('parent_id', $root->id)->where('level_id', $level->id)->count();
                $node = NodeLevels::ensureChildNode($root, $level, (string) $title);
                $groups += Product::where('parent_id', $root->id)->where('level_id', $level->id)->count() - $before;
                $moved += Product::whereIn('id', $values->pluck('entity_id'))->update(['parent_id' => $node->id]);
                // The text is now the node itself
                DB::table('attribute_values')->whereIn('id', $values->pluck('id'))->delete();
            });
        }

        return [$groups, $moved];
    }
}
