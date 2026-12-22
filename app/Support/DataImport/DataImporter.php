<?php

namespace App\Support\DataImport;

use App\Support\DataImport\Entities\ChartOfAccountsEntity;
use App\Support\DataImport\Entities\EmployeesEntity;
use App\Support\DataImport\Entities\OpenInvoicesEntity;
use App\Support\DataImport\Entities\OpeningBalancesEntity;
use App\Support\DataImport\Entities\PartiesEntity;
use App\Support\DataImport\Entities\ProjectsBoqEntity;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The migration wizard engine: template → map columns → validate every row → commit all rows in one
 * transaction (nothing is saved if any row fails) → roll a whole batch back later.
 */
final class DataImporter
{
    /** In the order a migration should follow. */
    public static function entities(): array
    {
        $list = [
            new ChartOfAccountsEntity(),
            new OpeningBalancesEntity(),
            new PartiesEntity('customers'),
            new PartiesEntity('suppliers'),
            new EmployeesEntity(),
            new OpenInvoicesEntity('open_invoices'),
            new OpenInvoicesEntity('open_bills'),
            new ProjectsBoqEntity(),
        ];

        return collect($list)->keyBy(fn ($e) => $e->key())->all();
    }

    public static function entity(string $key): ImportEntity
    {
        return self::entities()[$key] ?? throw new ImportException(__('نوع بيانات غير معروف.'));
    }

    public static function cacheKey(int $facilityId, int $userId, string $token): string
    {
        return 'data-import:' . $facilityId . ':' . $userId . ':' . $token;
    }

    /**
     * Puts rows that came from somewhere other than a file (an accounting system) into the wizard,
     * so they go through the same mapping, validation report, commit and rollback. Returns the token.
     * @param array<int, array<string, mixed>> $rows  rows keyed by the entity's field keys
     */
    public static function stash(int $facilityId, int $userId, string $entityKey, array $rows, string $source): string
    {
        $entity = self::entity($entityKey);
        $keys = array_keys($entity->fields());
        $grid = [];
        $n = 1;
        foreach ($rows as $r) {
            $grid[++$n] = array_map(fn ($k) => $r[$k] ?? null, $keys);
        }
        if (!$grid) {
            throw new ImportException(__('لم يرجع النظام أي بيانات من هذا النوع.'));
        }
        $token = \Illuminate\Support\Str::random(24);
        \Illuminate\Support\Facades\Cache::put(self::cacheKey($facilityId, $userId, $token), [
            'entity' => $entityKey, 'file' => $source, 'headers' => array_map(fn ($f) => $f['label'], array_values($entity->fields())),
            'rows' => $grid, 'mapping' => array_combine(array_keys($keys), $keys),
        ], 3600);

        return $token;
    }

    /** Sheet header index => field key, guessed from labels and aliases. */
    public static function guessMapping(ImportEntity $entity, array $headers): array
    {
        $norm = fn ($s) => trim(preg_replace('/[\s_\-\.:\*]+/u', ' ', mb_strtolower(str_replace(['أ', 'إ', 'آ', 'ة'], ['ا', 'ا', 'ا', 'ه'], (string) $s))));
        $map = [];
        $used = [];
        foreach ($headers as $i => $h) {
            $hn = $norm($h);
            if ($hn === '') {
                continue;
            }
            foreach ($entity->fields() as $key => $f) {
                if (isset($used[$key])) {
                    continue;
                }
                $names = array_map($norm, array_merge([$key, $f['label']], $f['aliases'] ?? []));
                if (in_array($hn, $names, true)) {
                    $map[$i] = $key;
                    $used[$key] = true;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Applies the mapping and casts every cell.
     * @return array{0: array<int, array>, 1: array<int, string[]>} rows by sheet row number, errors by row (0 = whole file)
     */
    public static function prepare(ImportEntity $entity, array $rawRows, array $mapping): array
    {
        $fields = $entity->fields();
        $errors = [];
        $mapped = array_flip(array_filter($mapping));
        foreach ($fields as $key => $f) {
            if (!empty($f['required']) && !isset($mapped[$key])) {
                $errors[0][] = __('العمود «:f» مطلوب ولم يربط بعمود من الملف.', ['f' => $f['label']]);
            }
        }
        $rows = [];
        foreach ($rawRows as $n => $cells) {
            $row = array_fill_keys(array_keys($fields), null);
            foreach ($mapping as $i => $key) {
                if (!$key || !isset($fields[$key])) {
                    continue;
                }
                [$v, $err] = SheetReader::cast($cells[$i] ?? null, $fields[$key]);
                if ($err) {
                    $errors[$n][] = $fields[$key]['label'] . ': ' . $err;
                }
                $row[$key] = $v;
            }
            foreach ($fields as $key => $f) {
                if (!empty($f['required']) && isset($mapped[$key]) && $row[$key] === null && empty($errors[$n])) {
                    $errors[$n][] = __('«:f» فارغ.', ['f' => $f['label']]);
                }
            }
            $rows[$n] = $row;
        }

        return [$rows, $errors];
    }

    /** @return array<int, string[]> all problems; empty = ready to commit */
    public static function check(ImportEntity $entity, array $rows, array $castErrors, ImportContext $ctx): array
    {
        if (!empty($castErrors[0])) {
            return $castErrors;   // missing required columns: row checks would only repeat it
        }
        $clean = array_diff_key($rows, $castErrors);
        $errors = $castErrors;
        foreach ($entity->validate($clean, $ctx) as $n => $msgs) {
            foreach ($msgs as $m) {
                $errors[$n][] = $m;
            }
        }
        ksort($errors);

        return $errors;
    }

    /** All or nothing. Returns the batch id. */
    public static function commit(ImportEntity $entity, array $rows, ImportContext $ctx, ?string $fileName): int
    {
        return DB::transaction(function () use ($entity, $rows, $ctx, $fileName) {
            $ctx->batchId = DB::table('import_batches')->insertGetId([
                'facility_id' => $ctx->fid(), 'user_id' => $ctx->user->id, 'entity' => $entity->key(),
                'file_name' => $fileName ? mb_substr($fileName, 0, 250) : null, 'status' => 'committed',
                'options' => json_encode($ctx->options, JSON_UNESCAPED_UNICODE), 'row_count' => count($rows),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // validate again inside the transaction: the data may have changed since the preview
            $errors = $entity->validate($rows, $ctx);
            if ($errors) {
                throw new ImportException(__('تغيرت البيانات منذ المعاينة؛ أعد التحقق. (:n مشكلة)', ['n' => count($errors)]));
            }
            $summary = $entity->commit($rows, $ctx);
            DB::table('import_batches')->where('id', $ctx->batchId)->update(['summary' => json_encode($summary, JSON_UNESCAPED_UNICODE)]);

            return $ctx->batchId;
        });
    }

    /**
     * Undo a whole batch. Refused when something was built on top of it since (a payment on an imported
     * invoice, a journal on an imported account, an imported project now used by a contract…).
     */
    public static function rollback(int $batchId, ImportContext $ctx): void
    {
        DB::transaction(function () use ($batchId, $ctx) {
            $batch = DB::table('import_batches')->where('id', $batchId)->where('facility_id', $ctx->fid())->lockForUpdate()->first();
            if (!$batch || $batch->status !== 'committed') {
                throw new ImportException(__('الدفعة غير موجودة أو تم التراجع عنها.'));
            }
            $records = DB::table('import_batch_records')->where('import_batch_id', $batchId)->orderByDesc('id')->get()->groupBy('record_table');
            $ids = fn ($t) => $records->get($t, collect())->pluck('record_id')->all();

            self::assertUnused($ids, $ctx);

            foreach ($ids('journal_entries') as $jid) {
                $j = \App\Models\JournalEntry::where('facility_id', $ctx->fid())->find($jid);
                if ($j && !$j->reversed_by_id && !\App\Models\JournalEntry::where('reversal_of_id', $j->id)->exists()) {
                    \App\Services\JournalService::reverse($j, __('تراجع عن دفعة استيراد #:id', ['id' => $batchId]));
                }
            }
            if ($b = $ids('boq_items')) {
                DB::table('boq_item_translations')->whereIn('boq_item_id', $b)->delete();
                DB::table('boq_items')->where('facility_id', $ctx->fid())->whereIn('id', $b)->delete();
            }
            if ($p = $ids('products')) {
                DB::table('product_translations')->whereIn('product_id', $p)->delete();
                DB::table('products')->where('facility_id', $ctx->fid())->whereIn('id', $p)->delete();
            }
            if ($i = $ids('invoices')) {
                DB::table('invoices')->where('facility_id', $ctx->fid())->whereIn('id', $i)->delete();
            }
            if ($e = $ids('employees')) {
                DB::table('employee_translations')->whereIn('employee_id', $e)->delete();
                DB::table('employees')->where('facility_id', $ctx->fid())->whereIn('id', $e)->delete();
            }
            if ($s = $ids('suppliers')) {
                DB::table('suppliers')->where('facility_id', $ctx->fid())->whereIn('id', $s)->delete();
            }
            if ($t = $ids('tenants')) {
                DB::table('tenant_translations')->whereIn('tenant_id', $t)->delete();
                DB::table('tenants')->where('facility_id', $ctx->fid())->whereIn('id', $t)->delete();
            }
            // accounts: children before parents (records are newest first)
            foreach ($ids('chart_of_accounts') as $aid) {
                DB::table('chart_of_accounts')->where('facility_id', $ctx->fid())->where('id', $aid)->delete();
            }
            DB::table('import_batches')->where('id', $batchId)->update(['status' => 'rolled_back', 'rolled_back_at' => now(), 'rolled_back_by' => $ctx->user->id, 'updated_at' => now()]);
            \App\Support\Performance\LedgerVersion::bump($ctx->fid());
        });
    }

    private static function assertUnused(\Closure $ids, ImportContext $ctx): void
    {
        $why = [];
        if (($i = $ids('invoices')) && DB::table('payments')->whereIn('invoice_id', $i)->exists()) {
            $why[] = __('سجلت دفعات على فواتير من هذه الدفعة');
        }
        if (($a = $ids('chart_of_accounts')) && DB::table('accounting_entries')->whereIn('account_id', $a)->exists()) {
            $why[] = __('توجد قيود على حسابات من هذه الدفعة');
        }
        if (($a = $ids('chart_of_accounts')) && DB::table('chart_of_accounts')->whereIn('parent_account_id', $a)->whereNotIn('id', $a)->exists()) {
            $why[] = __('أضيفت حسابات فرعية تحت حسابات من هذه الدفعة');
        }
        if (($p = $ids('products')) && (DB::table('contracts')->whereIn('product_id', $p)->exists() || DB::table('project_phases')->whereIn('product_id', $p)->exists())) {
            $why[] = __('مشاريع من هذه الدفعة صار لها عقود أو جدول زمني');
        }
        if (($b = $ids('boq_items')) && DB::table('phase_boq_items')->whereIn('boq_item_id', $b)->exists()) {
            $why[] = __('بنود من هذه الدفعة مربوطة بمراحل الجدول');
        }
        if (($e = $ids('employees')) && DB::table('payroll_items')->whereIn('employee_id', $e)->exists()) {
            $why[] = __('دخل موظفون من هذه الدفعة في مسير رواتب');
        }
        if ($why) {
            throw new ImportException(__('لا يمكن التراجع: ') . implode('، ', $why) . '.');
        }
    }

    /** An .xlsx with the headers, one example row, and the notes. */
    public static function template(ImportEntity $entity): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($entity->label(), 0, 30));
        $sheet->setRightToLeft(true);
        $col = 1;
        foreach ($entity->fields() as $f) {
            $sheet->setCellValue([$col, 1], $f['label'] . (!empty($f['required']) ? ' *' : ''));
            $sheet->setCellValueExplicit([$col, 2], (string) ($f['example'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->getColumnDimensionByColumn($col)->setWidth(22);
            $col++;
        }
        $sheet->getStyle([1, 1, $col - 1, 1])->getFont()->setBold(true);
        $notes = $book->createSheet();
        $notes->setTitle(__('تعليمات'));
        $notes->setRightToLeft(true);
        $notes->setCellValue('A1', $entity->notes());
        $notes->setCellValue('A2', __('الأعمدة المعلمة بـ * مطلوبة. احذف سطر المثال قبل الاستيراد. التواريخ بصيغة 2026-01-31.'));
        $notes->getColumnDimension('A')->setWidth(120);
        $book->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'tpl');
        (new Xlsx($book))->save($tmp);
        $bytes = file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
