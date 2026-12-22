<?php

namespace App\Support\DataImport\Entities;

use App\Models\ChartOfAccount;
use App\Services\FiscalYearService;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;

class OpeningBalancesEntity extends ImportEntity
{
    public function key(): string
    {
        return 'opening_balances';
    }

    public function label(): string
    {
        return __('الأرصدة الافتتاحية');
    }

    public function fields(): array
    {
        return [
            'code' => ['label' => __('رقم الحساب'), 'required' => true, 'type' => 'string', 'aliases' => ['account code', 'code', 'الحساب', 'رمز الحساب'], 'example' => '1105'],
            'debit' => ['label' => __('مدين'), 'required' => false, 'type' => 'number', 'aliases' => ['debit', 'dr', 'مدين'], 'example' => '250000'],
            'credit' => ['label' => __('دائن'), 'required' => false, 'type' => 'number', 'aliases' => ['credit', 'cr', 'دائن'], 'example' => ''],
        ];
    }

    public function options(ImportContext $ctx): array
    {
        return [
            'as_of' => ['label' => __('تاريخ الأرصدة الافتتاحية'), 'type' => 'date', 'required' => true],
            'balance_to_equity' => ['label' => __('الفرق بين المدين والدائن يذهب إلى حساب الأرصدة الافتتاحية في حقوق الملكية'), 'type' => 'bool'],
        ];
    }

    public function notes(): string
    {
        return __('سطر لكل حساب: مدين أو دائن. ترحل كلها في قيد واحد بتاريخ تختاره، ويجب أن تكون الفترة المحاسبية لهذا التاريخ مفتوحة.');
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $accounts = ChartOfAccount::where('facility_id', $ctx->fid())->pluck('id', 'account_code')->mapWithKeys(fn ($v, $k) => [(string) $k => $v]);
        $parents = ChartOfAccount::where('facility_id', $ctx->fid())->whereNotNull('parent_account_id')->pluck('parent_account_id')->flip();
        $errors = [];
        $dr = 0;
        $cr = 0;
        foreach ($rows as $n => $r) {
            $id = $accounts[$r['code']] ?? null;
            if (!$id) {
                $errors[$n][] = __('الحساب :c غير موجود في دليل الحسابات (استورد الدليل أولا).', ['c' => $r['code']]);
            } elseif (isset($parents[$id])) {
                $errors[$n][] = __('الحساب :c رئيسي؛ ضع الرصيد على حساب فرعي.', ['c' => $r['code']]);
            }
            $d = (float) ($r['debit'] ?? 0);
            $c = (float) ($r['credit'] ?? 0);
            if ($d < 0 || $c < 0) {
                $errors[$n][] = __('المبالغ لا تكون سالبة؛ ضع الرصيد في العمود الآخر.');
            }
            if ($d > 0 && $c > 0) {
                $errors[$n][] = __('السطر يكون مدينا أو دائنا، ليس الاثنين.');
            }
            if ($d == 0 && $c == 0) {
                $errors[$n][] = __('لا يوجد مبلغ.');
            }
            $dr += $d;
            $cr += $c;
        }
        if (abs($dr - $cr) >= 0.01 && empty($ctx->options['balance_to_equity'])) {
            $errors[0][] = __('مجموع المدين :d لا يساوي مجموع الدائن :c. وازن الملف أو اختر تحميل الفرق على حقوق الملكية.', ['d' => number_format($dr, 2), 'c' => number_format($cr, 2)]);
        }
        if (empty($ctx->options['as_of'])) {
            $errors[0][] = __('اختر تاريخ الأرصدة الافتتاحية.');
        }

        return self::merge($errors, $this->duplicatesInFile($rows, 'code', __('رقم الحساب')));
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $accounts = ChartOfAccount::where('facility_id', $ctx->fid())->pluck('id', 'account_code')->mapWithKeys(fn ($v, $k) => [(string) $k => $v]);
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = ['account_id' => $accounts[$r['code']], 'debit' => (float) ($r['debit'] ?? 0), 'credit' => (float) ($r['credit'] ?? 0)];
        }
        $journal = app(FiscalYearService::class)->postOpeningBalances($ctx->fid(), $ctx->options['as_of'], $lines, !empty($ctx->options['balance_to_equity']));
        $ctx->track('journal_entries', $journal->id);

        return ['journal' => $journal->number ?? $journal->id, 'lines' => count($lines)];
    }
}
