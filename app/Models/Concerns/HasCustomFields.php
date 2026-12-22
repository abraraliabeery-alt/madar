<?php

namespace App\Models\Concerns;

use App\Models\AttributeValue;
use App\Support\CustomFields;

/** Marks a record type as flexible: its company-defined field values go away with it. */
trait HasCustomFields
{
    public static function bootHasCustomFields(): void
    {
        $purge = fn ($model) => AttributeValue::where('entity_type', CustomFields::keyFor($model))->where('entity_id', $model->getKey())->delete();

        static::deleted(function ($model) use ($purge) {
            if (!method_exists($model, 'isForceDeleting')) {
                $purge($model);
            }
        });
        if (method_exists(static::class, 'forceDeleted')) {
            static::forceDeleted($purge);
        }
    }

    public function customValues()
    {
        return CustomFields::values($this);
    }
}
