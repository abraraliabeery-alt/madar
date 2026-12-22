<?php

namespace App\Support\DataImport\Entities;

use App\Models\ChartOfAccount;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;

class ChartOfAccountsEntity extends ImportEntity
{
    private const TYPES = [
        'asset' => ['أصول', 'أصل', 'assets', 'اصول'],
        'liability' => ['خصوم', 'التزامات', 'liabilities', 'التزام'],
        'equity' => ['حقوق ملكية', 'حقوق الملكية', 'رأس المال', 'capital'],
        'revenue' => ['إيرادات', 'ايرادات', 'إيراد', 'income', 'revenues', 'sales'],
        'expense' => ['مصروفات', 'مصاريف', 'مصروف', 'expenses', 'cost'],
    ];

    private const CATEGORY = ['asset' => 'current_asset', 'liability' => 'current_liability', 'equity' => 'equity', 'revenue' => 'operating_revenue', 'expense' => 'operating_expense'];

    public function key(): string
    {
        return 'chart_of_accounts';
    }

    public function label(): string
    {
        return __('دليل الحسابات');
    }

    public function fields(): array
    {
        return [
            'code' => ['label' => __('رقم الحساب'), 'required' => true, 'type' => 'string', 'aliases' => ['account code', 'code', 'رمز الحساب', 'الرقم'], 'example' => '1105'],
            'name_ar' => ['label' => __('اسم الحساب (عربي)'), 'required' => true, 'type' => 'string', 'aliases' => ['اسم الحساب', 'account name', 'name', 'الاسم'], 'example' => 'بنك الراجحي'],
            'name_en' => ['label' => __('اسم الحساب (إنجليزي)'), 'required' => false, 'type' => 'string', 'aliases' => ['english name', 'name en'], 'example' => 'Al Rajhi Bank'],
            'type' => ['label' => __('النوع'), 'required' => true, 'type' => 'enum', 'values' => self::TYPES, 'aliases' => ['account type', 'نوع الحساب', 'type'], 'example' => 'أصول'],
            'parent_code' => ['label' => __('رقم الحساب الأب'), 'required' => false, 'type' => 'string', 'aliases' => ['parent', 'parent code', 'parent account', 'الحساب الأب', 'الحساب الرئيسي', 'الأب'], 'example' => '1100'],
        ];
    }

    public function notes(): string
    {
        return __('النوع: أصول، خصوم، حقوق ملكية، إيرادات، مصروفات. الحساب الأب إما موجود في دليلك أو في سطر سابق بالملف.');
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $existing = ChartOfAccount::where('facility_id', $ctx->fid())->pluck('account_type', 'account_code')->mapWithKeys(fn ($v, $k) => [(string) $k => $v]);
        $inFile = [];
        foreach ($rows as $r) {
            if ($r['code'] !== null) {
                $inFile[$r['code']] = $r['type'];
            }
        }
        $errors = [];
        foreach ($rows as $n => $r) {
            if ($r['code'] !== null && !preg_match('/^[0-9A-Za-z.\-]{1,20}$/', $r['code'])) {
                $errors[$n][] = __('رقم الحساب يقبل أرقاما وحروفا لاتينية فقط.');
            }
            if ($r['code'] !== null && $existing->has($r['code'])) {
                $errors[$n][] = __('الحساب :c موجود مسبقا في دليلك.', ['c' => $r['code']]);
            }
            if ($r['parent_code'] !== null) {
                $parentType = $existing[$r['parent_code']] ?? $inFile[$r['parent_code']] ?? null;
                if (!$parentType) {
                    $errors[$n][] = __('الحساب الأب :c غير موجود.', ['c' => $r['parent_code']]);
                } elseif ($r['type'] && $parentType !== $r['type']) {
                    $errors[$n][] = __('نوع الحساب يختلف عن نوع الحساب الأب.');
                } elseif ($r['parent_code'] === $r['code']) {
                    $errors[$n][] = __('الحساب لا يكون أبا لنفسه.');
                }
            }
        }

        return self::merge($errors, $this->duplicatesInFile($rows, 'code', __('رقم الحساب')));
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $ids = ChartOfAccount::where('facility_id', $ctx->fid())->pluck('id', 'account_code')->mapWithKeys(fn ($v, $k) => [(string) $k => $v])->all();
        $levels = ChartOfAccount::where('facility_id', $ctx->fid())->pluck('level', 'account_code')->mapWithKeys(fn ($v, $k) => [(string) $k => $v])->all();
        $pending = $rows;
        $created = 0;
        // parents first, whatever their order in the file
        for ($pass = 0; $pending && $pass < 20; $pass++) {
            foreach ($pending as $n => $r) {
                if ($r['parent_code'] !== null && !isset($ids[$r['parent_code']])) {
                    continue;
                }
                $a = ChartOfAccount::create([
                    'facility_id' => $ctx->fid(), 'created_by' => $ctx->user->id,
                    'account_code' => $r['code'], 'account_name_ar' => $r['name_ar'], 'account_name_en' => $r['name_en'] ?: $r['name_ar'],
                    'account_type' => $r['type'], 'account_category' => self::CATEGORY[$r['type']],
                    'normal_balance' => in_array($r['type'], ['asset', 'expense'], true) ? 'debit' : 'credit',
                    'parent_account_id' => $r['parent_code'] !== null ? $ids[$r['parent_code']] : null,
                    'level' => $r['parent_code'] !== null ? (int) ($levels[$r['parent_code']] ?? 1) + 1 : 1,
                    'is_active' => true, 'is_system' => false, 'opening_balance' => 0, 'current_balance' => 0,
                ]);
                $ids[$r['code']] = $a->id;
                $levels[$r['code']] = $a->level;
                $ctx->track('chart_of_accounts', $a->id);
                $created++;
                unset($pending[$n]);
            }
        }

        return ['created' => $created];
    }
}
