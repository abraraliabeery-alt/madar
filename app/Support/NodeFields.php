<?php

namespace App\Support;

use App\Models\Attribute;
use Illuminate\Validation\ValidationException;

/**
 * Which fields a product / project / tree node shows: the fields of its level (the company's own), the fields of its
 * category (platform-wide and the company's own) and the company's fields for every product. Never another company's.
 */
class NodeFields
{
    public static function query(int $facilityId, ?int $categoryId, ?int $levelId)
    {
        return Attribute::visibleTo($facilityId)->where('attributes.is_active', true)
            ->where(function ($q) use ($facilityId, $categoryId, $levelId) {
                if ($levelId) {
                    $q->where(fn ($l) => $l->where('attributes.level_id', $levelId)->where('attributes.facility_id', $facilityId));
                }
                $q->orWhere(function ($c) use ($facilityId, $categoryId) {
                    $c->whereNull('attributes.level_id')->where(function ($x) use ($facilityId, $categoryId) {
                        $categoryId && $x->where('attributes.category_id', $categoryId);
                        $x->orWhere(fn ($own) => $own->whereNull('attributes.category_id')->where('attributes.facility_id', $facilityId));
                    });
                });
            })
            ->with(['translations', 'options'])->orderBy('attributes.level_id', 'desc')->orderBy('attributes.id');
    }

    /** Required fields left empty in posted rows attributes[id][value]: one message per field, in its own name. */
    public static function assertRequired(array $posted, int $facilityId, ?int $categoryId, ?int $levelId): void
    {
        $posted = collect($posted)->mapWithKeys(fn ($r, $k) => [(int) (is_array($r) ? ($r['attribute_id'] ?? $k) : $k) => is_array($r) ? ($r['value'] ?? null) : $r]);
        $errors = [];
        foreach (self::query($facilityId, $categoryId, $levelId)->where('attributes.required', true)->get() as $attr) {
            if (trim((string) ($posted[$attr->id] ?? '')) === '') {
                $errors["attributes.{$attr->id}.value"] = __('اكتب :field', ['field' => $attr->getTranslatedName(app()->getLocale())]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
