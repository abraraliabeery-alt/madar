<?php

namespace App\Support;

use App\Models\Facility;
use App\Models\NodeLevel;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The levels of a company's project tree: templates, the shape (which level may sit under which) and the checks that
 * keep every node in its own company and in an allowed place. Nothing here reads a level's name.
 */
class NodeLevels
{
    /** Template key => label in the current language. */
    public static function templates(): array
    {
        $locale = app()->getLocale();

        return collect(config('node_levels.templates', []))
            ->map(fn ($t, $key) => $t['label'][$locale] ?? $t['label']['ar'] ?? $key)->all();
    }

    public static function defaultTemplateFor(?Facility $facility): string
    {
        return $facility && $facility->isContractor() ? 'contractor' : 'developer';
    }

    /** The facility's levels in order (with translations); a company with none yet gets its default template first. */
    public static function for(int $facilityId, bool $activeOnly = false): Collection
    {
        self::ensureFor($facilityId);

        return NodeLevel::forFacility($facilityId)->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->with(['translations', 'children'])->ordered()->get();
    }

    public static function ensureFor(int $facilityId): void
    {
        if (!NodeLevel::forFacility($facilityId)->exists()) {
            $facility = Facility::find($facilityId);
            // A developer that also builds (lifecycle mode) starts with both trees joined: contractor levels, then developer ones
            $templates = $facility?->facilityCategory?->platform_mode === 'lifecycle'
                ? (array) config('node_levels.hybrid_links.templates', [])
                : [self::defaultTemplateFor($facility)];
            foreach ($templates as $template) {
                self::apply($facilityId, $template);
            }
        }
    }

    /**
     * Copy a template's levels into the facility. Levels whose key the facility already has are kept as they are
     * (names the company edited are never overwritten); missing ones are added and the template's links are added.
     * Returns the number of levels created.
     */
    public static function apply(int $facilityId, string $template): int
    {
        $def = config("node_levels.templates.{$template}");
        if (!$def) {
            throw new \InvalidArgumentException('Unknown level template: ' . $template);
        }

        return DB::transaction(function () use ($facilityId, $def) {
            $created = 0;
            $byKey = NodeLevel::forFacility($facilityId)->whereNotNull('key')->get()->keyBy('key');
            $sort = (int) NodeLevel::forFacility($facilityId)->max('sort');
            foreach ($def['levels'] as $key => $l) {
                if ($byKey->has($key)) {
                    continue;
                }
                $level = NodeLevel::create([
                    'facility_id' => $facilityId, 'key' => $key, 'sort' => $sort += 10, 'icon' => $l['icon'] ?? null, 'is_active' => true,
                    'is_project_root' => (bool) ($l['is_project_root'] ?? false),
                    'is_sellable' => (bool) ($l['is_sellable'] ?? false),
                    'has_area' => (bool) ($l['has_area'] ?? false),
                ]);
                foreach ($l['names'] as $locale => [$name, $plural]) {
                    $level->translations()->create(['locale' => $locale, 'name' => $name, 'plural_name' => $plural]);
                }
                $byKey[$key] = $level;
                $created++;
            }
            foreach ($def['levels'] as $key => $l) {
                $ids = collect($l['children'] ?? [])->map(fn ($k) => $byKey[$k]->id ?? null)->filter()->all();
                $ids && $byKey[$key]->children()->syncWithoutDetaching($ids);
            }

            return $created;
        });
    }

    /** The facility's main project level (first active project level). */
    public static function projectLevel(int $facilityId): ?NodeLevel
    {
        self::ensureFor($facilityId);

        return NodeLevel::forFacility($facilityId)->where('is_project_root', true)->where('is_active', true)->ordered()->first()
            ?? NodeLevel::forFacility($facilityId)->where('is_project_root', true)->ordered()->first();
    }

    /** A node's level for tree rules: its own, or the project level for projects made before levels existed. */
    public static function effectiveLevel(Product $node): ?NodeLevel
    {
        if ($node->level_id) {
            return $node->relationLoaded('level') ? $node->level : NodeLevel::find($node->level_id);
        }

        return $node->parent_id === null && $node->facility_id ? self::projectLevel((int) $node->facility_id) : null;
    }

    /** Active levels allowed directly under a node. */
    public static function childLevelsOf(Product $node): Collection
    {
        $level = self::effectiveLevel($node);

        return $level ? $level->allowedChildren() : collect();
    }

    /** Sellable levels allowed directly under a node, in order. */
    public static function sellableChildLevelsOf(Product $node): Collection
    {
        return self::childLevelsOf($node)->where('is_sellable', true)->values();
    }

    /**
     * Throw a validation error unless $level may be placed under $parent in $facilityId (and $node, when editing,
     * is not moved under itself). Every record must belong to the same facility.
     */
    public static function assertPlacement(int $facilityId, ?Product $parent, ?NodeLevel $level, ?Product $node = null, string $field = 'level_id'): void
    {
        if ($level && (int) $level->facility_id !== $facilityId) {
            throw ValidationException::withMessages([$field => __('المستوى المختار غير موجود')]);
        }
        if ($level && !$level->is_active && (!$node || (int) $node->level_id !== $level->id)) {
            throw ValidationException::withMessages([$field => __('هذا المستوى معطل')]);
        }
        if ($parent && (int) $parent->facility_id !== $facilityId) {
            throw ValidationException::withMessages(['parent_id' => __('العنصر الأب غير موجود')]);
        }
        if ($node && $parent && $node->exists && $node->isSelfOrDescendant($parent->id)) {
            throw ValidationException::withMessages(['parent_id' => __('ما يصير العنصر يكون تحت نفسه أو تحت أحد فروعه')]);
        }
        if (!$level) {
            return;
        }
        if ($parent) {
            $parentLevel = self::effectiveLevel($parent);
            if ($parentLevel && !$parentLevel->allows($level)) {
                throw ValidationException::withMessages([$field => __(':child لا يمكن إضافته تحت :parent. عدل الترتيب من شاشة مستويات المشاريع.', [
                    'child' => $level->getTranslatedName(), 'parent' => $parentLevel->getTranslatedName(),
                ])]);
            }

            return;
        }
        // At the top of a tree: a project level, or a level no other level holds (e.g. a land that later takes projects)
        if (!$level->is_project_root && $level->parents()->exists()) {
            throw ValidationException::withMessages(['parent_id' => __('اختر العنصر الذي يتبع له :level', ['level' => $level->getTranslatedName()])]);
        }
    }

    /**
     * The level that sits between a project and its sellable units (created, with a neutral name, when the company has
     * none), used to give old data a real node instead of a text field.
     */
    public static function intermediateLevel(int $facilityId): NodeLevel
    {
        $project = self::projectLevel($facilityId);
        $children = $project ? $project->children()->with('children')->ordered()->get() : collect();
        $found = $children->first(fn ($l) => !$l->is_sellable && !$l->is_project_root && $l->children->contains('is_sellable', true));
        if ($found) {
            return $found;
        }

        return DB::transaction(function () use ($facilityId, $project) {
            $level = NodeLevel::create([
                'facility_id' => $facilityId, 'sort' => (int) ($project?->sort ?? 0) + 5, 'icon' => 'fas fa-layer-group', 'is_active' => true,
            ]);
            foreach (config('node_levels.generic_intermediate', ['ar' => ['مجموعة', 'مجموعات']]) as $locale => [$name, $plural]) {
                $level->translations()->create(['locale' => $locale, 'name' => $name, 'plural_name' => $plural]);
            }
            $project?->children()->syncWithoutDetaching([$level->id]);
            $sellable = NodeLevel::forFacility($facilityId)->where('is_sellable', true)->pluck('id')->all();
            $sellable && $level->children()->syncWithoutDetaching($sellable);

            return $level;
        });
    }

    /** The sellable level a unit takes under $parent: the first sellable child level, else the facility's first sellable level. */
    public static function unitLevelUnder(Product $parent): ?NodeLevel
    {
        return self::sellableChildLevelsOf($parent)->first()
            ?? NodeLevel::forFacility((int) $parent->facility_id)->where('is_sellable', true)->where('is_active', true)->ordered()->first();
    }

    /** A direct child of $parent at $level titled $title: found, or created like any node. */
    public static function ensureChildNode(Product $parent, NodeLevel $level, string $title): Product
    {
        $existing = Product::where('facility_id', $parent->facility_id)->where('parent_id', $parent->id)->where('level_id', $level->id)
            ->whereHas('translations', fn ($q) => $q->where('title', $title))->first();
        if ($existing) {
            return $existing;
        }
        $node = new Product();
        $node->forceFill([
            'facility_id' => $parent->facility_id, 'owner_user_id' => $parent->owner_user_id, 'parent_id' => $parent->id,
            'level_id' => $level->id, 'city_id' => $parent->city_id, 'is_active' => true,
        ])->save();
        foreach (array_keys(config('locales.available', ['ar' => []])) as $locale) {
            $node->translations()->create(['locale' => $locale, 'title' => $title]);
        }

        return $node;
    }
}
