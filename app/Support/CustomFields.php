<?php

namespace App\Support;

use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Company-defined fields for any registered record type. Definitions live in `attributes`
 * (entity_type + facility_id), values in `attribute_values` — one typed column per type.
 *
 * To make another record type flexible: add it to ENTITIES, use HasCustomFields on its model,
 * and drop the <x-custom-fields> / <x-custom-fields-view> components into its forms.
 */
class CustomFields
{
    public const TYPES = ['text', 'textarea', 'number', 'date', 'boolean', 'select'];

    /** entity key => [model class, Arabic label] */
    public const ENTITIES = [
        'contract' => [\App\Models\Contract::class, 'العقود'],
        'purchase_order' => [\App\Models\PurchaseOrder::class, 'أوامر الشراء'],
        'employee' => [\App\Models\Employee::class, 'الموظفون'],
        'invoice' => [\App\Models\Invoice::class, 'الفواتير'],
        'subcontract' => [\App\Models\Subcontract::class, 'مقاولو الباطن'],
        'bank_guarantee' => [\App\Models\BankGuarantee::class, 'الضمانات البنكية'],
        'sample_order' => [\App\Models\SampleOrder::class, 'طلبات العينات'],
        'work_order' => [\App\Models\WorkOrder::class, 'أوامر العمل'],
        'delivery_note' => [\App\Models\DeliveryNote::class, 'إذونات التسليم'],
        'installation_order' => [\App\Models\InstallationOrder::class, 'أوامر التركيب'],
        'lead' => [\App\Models\Lead::class, 'العملاء المحتملون'],
        'quote' => [\App\Models\Quote::class, 'عروض الأسعار'],
        // client progress certificates only: subcontractor certificates and retention releases have no field form
        'client_certificate' => [\App\Models\PaymentCertificate::class, 'مستخلصات العميل'],
        'equipment' => [\App\Models\Equipment::class, 'المعدات'],
        'fixed_asset' => [\App\Models\FixedAsset::class, 'الأصول الثابتة'],
        're_sale' => [\App\Models\ReSale::class, 'عقود بيع الوحدات العقارية'],
        // shared project workspace: the fields of the company that wrote the record
        'workspace_rfi' => [\App\Models\WorkspaceRfi::class, 'طلبات الاستيضاح (RFI)'],
        'workspace_correspondence' => [\App\Models\WorkspaceCorrespondence::class, 'المراسلات بين الشركات'],
        'workspace_document' => [\App\Models\WorkspaceDocument::class, 'مستندات المشروع المشتركة'],
    ];

    public static function entities(): array
    {
        return collect(self::ENTITIES)->map(fn ($e) => __($e[1]))->all();
    }

    public static function keyFor(Model $entity): string
    {
        foreach (self::ENTITIES as $key => [$class]) {
            if ($entity instanceof $class) {
                return $key;
            }
        }
        throw new \InvalidArgumentException('Record type is not registered for custom fields: ' . $entity::class);
    }

    /** Active fields this facility defined for the record type, in creation order. */
    public static function fields(string $entity, ?int $facilityId): Collection
    {
        abort_unless(isset(self::ENTITIES[$entity]), 404);

        return $facilityId
            ? Attribute::where('facility_id', $facilityId)->where('entity_type', $entity)->where('is_active', true)
                ->with(['translations', 'options'])->orderBy('id')->get()
            : collect();
    }

    private static function rules(Collection $fields): array
    {
        $rules = [];
        foreach ($fields as $f) {
            $r = [$f->required ? 'required' : 'nullable'];
            switch ($f->type) {
                case 'number':
                    $r = array_merge($r, ['numeric', 'decimal:0,4']);
                    $f->min_value !== null && $r[] = 'min:' . (float) $f->min_value;
                    $f->max_value !== null && $r[] = 'max:' . (float) $f->max_value;
                    break;
                case 'date':
                    $r[] = 'date';
                    break;
                case 'boolean':
                    $r[] = Rule::in(['0', '1']);
                    break;
                case 'select':
                    $r[] = Rule::in($f->options->pluck('id')->map(fn ($i) => (string) $i)->all());
                    break;
                default:
                    $r = array_merge($r, ['string', 'max:' . ($f->type === 'textarea' ? 5000 : 255)]);
            }
            $rules['cf.' . $f->id] = $r;
        }

        return $rules;
    }

    /** Validate the submitted `cf[<id>]` values of a form; redirects back with errors like any form request. */
    public static function validate(Request $request, string $entity, ?int $facilityId): void
    {
        $fields = self::fields($entity, $facilityId);
        if ($fields->isEmpty()) {
            return;
        }
        $names = $fields->mapWithKeys(fn ($f) => ['cf.' . $f->id => $f->getTranslatedName() ?: __('حقل')])->all();
        Validator::make($request->all(), self::rules($fields), [], $names)->validate();
    }

    /** Store the submitted values (already validated). Fields not in the input are untouched; empty clears. */
    public static function save(Model $entity, ?array $input): void
    {
        if (!$input || !$entity->facility_id) {
            return;
        }
        $key = self::keyFor($entity);
        $fields = self::fields($key, (int) $entity->facility_id);

        DB::transaction(function () use ($entity, $input, $key, $fields) {
            foreach ($fields as $f) {
                if (!array_key_exists($f->id, $input)) {
                    continue;
                }
                $raw = $input[$f->id];
                $where = ['attribute_id' => $f->id, 'entity_type' => $key, 'entity_id' => $entity->getKey()];
                if ($raw === null || $raw === '') {
                    AttributeValue::where($where)->delete();
                    continue;
                }
                $cols = ['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_bool' => null, 'option_id' => null];
                match ($f->type) {
                    'number' => $cols['value_number'] = $raw,
                    'date' => $cols['value_date'] = $raw,
                    'boolean' => $cols['value_bool'] = (bool) (int) $raw,
                    'select' => $cols['option_id'] = (int) $raw,
                    default => $cols['value_text'] = (string) $raw,
                };
                AttributeValue::updateOrCreate($where, ['facility_id' => $entity->facility_id] + $cols);
            }
        });
    }

    /** Saved values of a record, keyed by field id. */
    public static function values(Model $entity): Collection
    {
        return AttributeValue::where('entity_type', self::keyFor($entity))->where('entity_id', $entity->getKey())
            ->where('facility_id', $entity->facility_id)->with(['attribute', 'option'])->get()->keyBy('attribute_id');
    }

    /**
     * Narrow a list query by the company's fields. $input is the `cff` request array:
     * text => cff[id]=word, select/boolean => cff[id]=value, number/date => cff[id][min|max] / cff[id][from|to].
     * Only this facility's active fields count; blank or malformed entries are ignored, never an error.
     */
    public static function applyFilters($query, string $entity, Collection $fields, ?array $input)
    {
        $model = $query->getModel();
        foreach ($fields as $f) {
            $raw = $input[$f->id] ?? null;
            if ($raw === null || $raw === '' || $raw === []) {
                continue;
            }
            $where = match ($f->type) {
                'number' => self::range($raw, 'value_number', fn ($v) => is_numeric($v) ? (float) $v : null, 'min', 'max'),
                'date' => self::range($raw, 'value_date', fn ($v) => self::date($v), 'from', 'to'),
                'boolean' => is_scalar($raw) && in_array((string) $raw, ['0', '1'], true) ? [['value_bool', '=', (int) $raw]] : [],
                'select' => is_scalar($raw) && ctype_digit((string) $raw) ? [['option_id', '=', (int) $raw]] : [],
                default => is_scalar($raw) && trim((string) $raw) !== '' ? [['value_text', 'like', '%' . addcslashes(trim((string) $raw), '%_\\') . '%']] : [],
            };
            if ($where === []) {
                continue;
            }
            $query->whereExists(function ($q) use ($model, $entity, $f, $where) {
                $q->from('attribute_values')->selectRaw('1')
                    ->whereColumn('attribute_values.entity_id', $model->getQualifiedKeyName())
                    ->where('attribute_values.entity_type', $entity)
                    ->where('attribute_values.attribute_id', $f->id);
                foreach ($where as [$col, $op, $val]) {
                    $q->where('attribute_values.' . $col, $op, $val);
                }
            });
        }

        return $query;
    }

    private static function range($raw, string $col, callable $parse, string $lo, string $hi): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $w = [];
        ($min = $parse($raw[$lo] ?? null)) !== null && $w[] = [$col, '>=', $min];
        ($max = $parse($raw[$hi] ?? null)) !== null && $w[] = [$col, '<=', $max];

        return $w;
    }

    private static function date($v): ?string
    {
        try {
            return is_string($v) && $v !== '' ? \Carbon\Carbon::createFromFormat('Y-m-d', $v)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Values of many records at once for a list: [entity_id => [field_id => AttributeValue]] (no N+1). */
    public static function valuesForMany(string $entity, iterable $ids, ?int $facilityId): Collection
    {
        $ids = collect($ids)->unique()->values();
        if ($ids->isEmpty() || !$facilityId) {
            return collect();
        }

        return AttributeValue::where('entity_type', $entity)->where('facility_id', $facilityId)->whereIn('entity_id', $ids)
            ->with(['attribute', 'option'])->get()->groupBy('entity_id')->map->keyBy('attribute_id');
    }

    /** Raw value for pre-filling a form control. */
    public static function formValue(?AttributeValue $v): string
    {
        if (!$v) {
            return '';
        }

        return match ($v->attribute->type) {
            'number' => rtrim(rtrim((string) $v->value_number, '0'), '.'),
            'date' => $v->value_date?->toDateString() ?? '',
            'boolean' => $v->value_bool === null ? '' : ($v->value_bool ? '1' : '0'),
            'select' => (string) $v->option_id,
            default => (string) $v->value_text,
        };
    }
}
