<?php

namespace App\Support\DataImport\Entities;

use App\Models\Product;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;
use Illuminate\Support\Facades\DB;

/** One row per BOQ line; rows sharing a project name make one project (an existing project gets the lines appended). */
class ProjectsBoqEntity extends ImportEntity
{
    public function key(): string
    {
        return 'projects_boq';
    }

    public function label(): string
    {
        return __('المشاريع وجداول الكميات');
    }

    public function fields(): array
    {
        return [
            'project' => ['label' => __('اسم المشروع'), 'required' => true, 'type' => 'string', 'aliases' => ['project', 'project name', 'المشروع', 'اسم المشروع'], 'example' => 'فيلا حي الملقا'],
            'code' => ['label' => __('رمز البند'), 'required' => false, 'type' => 'string', 'aliases' => ['item code', 'code', 'رمز البند', 'رقم البند'], 'example' => 'A-100'],
            'description' => ['label' => __('وصف البند'), 'required' => true, 'type' => 'string', 'aliases' => ['description', 'item', 'الوصف', 'البند', 'وصف البند'], 'example' => 'خرسانة مسلحة للقواعد'],
            'unit' => ['label' => __('الوحدة'), 'required' => true, 'type' => 'string', 'aliases' => ['unit', 'uom', 'الوحدة'], 'example' => 'م3'],
            'quantity' => ['label' => __('الكمية'), 'required' => true, 'type' => 'number', 'aliases' => ['qty', 'quantity', 'الكمية'], 'example' => '120'],
            'unit_rate' => ['label' => __('سعر الوحدة'), 'required' => true, 'type' => 'number', 'aliases' => ['rate', 'unit rate', 'unit price', 'سعر الوحدة', 'السعر'], 'example' => '850'],
        ];
    }

    public function options(ImportContext $ctx): array
    {
        $cities = DB::table('cities')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();

        return ['city_id' => ['label' => __('مدينة المشاريع الجديدة'), 'type' => 'select', 'options' => $cities, 'required' => true]];
    }

    public function notes(): string
    {
        return __('سطر لكل بند. البنود التي تحمل نفس اسم المشروع تجمع في مشروع واحد؛ وإن كان المشروع موجودا تضاف البنود إليه.');
    }

    private function existingProjects(ImportContext $ctx): array
    {
        return DB::table('products as p')->join('product_translations as t', 't.product_id', '=', 'p.id')
            ->where('p.facility_id', $ctx->fid())->where(fn ($q) => \App\Models\Product::constrainToProjects($q, 'p'))->whereNull('p.deleted_at')
            ->pluck('p.id', 't.title')->mapWithKeys(fn ($id, $t) => [mb_strtolower(trim($t)) => $id])->all();
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $existing = $this->existingProjects($ctx);
        $codes = DB::table('boq_items')->where('facility_id', $ctx->fid())->whereIn('product_id', array_values($existing) ?: [0])->whereNotNull('code')
            ->get(['product_id', 'code'])->map(fn ($b) => $b->product_id . '|' . mb_strtolower($b->code))->flip();
        $errors = [];
        $seen = [];
        foreach ($rows as $n => $r) {
            if ($r['quantity'] !== null && $r['quantity'] < 0 || $r['unit_rate'] !== null && $r['unit_rate'] < 0) {
                $errors[$n][] = __('الكمية والسعر لا يكونان سالبين.');
            }
            if ($r['code'] !== null && $r['project'] !== null) {
                $p = mb_strtolower(trim($r['project']));
                $k = $p . '|' . mb_strtolower($r['code']);
                if (isset($seen[$k])) {
                    $errors[$n][] = __('رمز البند :c مكرر في نفس المشروع (السطر :r).', ['c' => $r['code'], 'r' => $seen[$k]]);
                }
                $seen[$k] = $n;
                if (isset($existing[$p]) && isset($codes[$existing[$p] . '|' . mb_strtolower($r['code'])])) {
                    $errors[$n][] = __('البند :c موجود مسبقا في المشروع.', ['c' => $r['code']]);
                }
            }
        }
        if (empty($ctx->options['city_id']) && collect($rows)->contains(fn ($r) => !isset($existing[mb_strtolower(trim((string) $r['project']))]))) {
            $errors[0][] = __('اختر مدينة المشاريع الجديدة.');
        }

        return $errors;
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $projects = $this->existingProjects($ctx);
        $locale = app()->getLocale();
        $newProjects = 0;
        $sort = [];
        foreach ($rows as $r) {
            $key = mb_strtolower(trim($r['project']));
            if (!isset($projects[$key])) {
                $p = Product::create(['facility_id' => $ctx->fid(), 'city_id' => (int) $ctx->options['city_id'], 'stage_entered_at' => now()]);
                \App\Models\ProductTranslation::create(['product_id' => $p->id, 'locale' => $locale, 'title' => trim($r['project'])]);
                $ctx->track('products', $p->id);
                $projects[$key] = $p->id;
                $newProjects++;
            }
            $pid = $projects[$key];
            $sort[$pid] ??= (int) DB::table('boq_items')->where('product_id', $pid)->max('sort');
            $id = DB::table('boq_items')->insertGetId([
                'facility_id' => $ctx->fid(), 'product_id' => $pid, 'code' => $r['code'], 'unit' => mb_substr($r['unit'], 0, 30),
                'quantity' => $r['quantity'], 'unit_rate' => $r['unit_rate'], 'sort' => $sort[$pid] += 10,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('boq_item_translations')->insert(['boq_item_id' => $id, 'locale' => $locale, 'description' => $r['description'], 'created_at' => now(), 'updated_at' => now()]);
            $ctx->track('boq_items', $id);
        }

        return ['projects' => $newProjects, 'items' => count($rows)];
    }
}
