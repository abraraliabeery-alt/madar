<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bill of quantities from the consultant's Excel sheet (or cells pasted from it), in two steps:
 *  1. preview — every row is read and checked, each problem is reported on its own row (nothing is saved);
 *  2. import — only after the preview, and either every row is valid or the user chose to import the valid rows only.
 * Columns are found by their header in Arabic or English; without a header the order is code, description, unit,
 * quantity, unit rate. Section headings (a description with no unit, quantity or rate) are skipped, not errors.
 */
class BoqImportService
{
    public const MAX_ROWS = 2000;

    public const HEADERS = [
        'code' => ['رقم البند', 'الرقم', 'رقم', 'البند رقم', 'م', 'code', 'item', 'item no', 'no', 'ref', '#'],
        'description' => ['وصف البند', 'الوصف', 'البيان', 'البند', 'وصف الأعمال', 'description', 'desc', 'item description'],
        'unit' => ['الوحدة', 'وحدة', 'وحدة القياس', 'unit', 'uom'],
        'quantity' => ['الكمية', 'كمية', 'الكميه', 'qty', 'quantity'],
        'unit_rate' => ['سعر الوحدة', 'السعر', 'الفئة', 'سعر', 'rate', 'unit rate', 'unit_rate', 'unit price', 'price'],
    ];

    public const UNITS = [
        'm3' => ['m3', 'م3', 'م³', 'متر مكعب', 'cum', 'cu.m'],
        'm2' => ['m2', 'م2', 'م²', 'متر مربع', 'sqm', 'sq.m'],
        'm' => ['m', 'م', 'م.ط', 'مط', 'متر طولي', 'متر', 'lm', 'rm'],
        'ton' => ['ton', 'طن', 't'],
        'kg' => ['kg', 'كجم', 'كغ', 'كيلو', 'كيلوجرام'],
        'no' => ['no', 'nos', 'عدد', 'حبة', 'قطعة', 'pcs', 'ea', 'each'],
        'ls' => ['ls', 'l.s', 'l.s.', 'مقطوعية', 'مقطوع', 'lump sum'],
        'day' => ['day', 'يوم', 'days'],
    ];

    public static function unitFrom(?string $value): ?string
    {
        $v = mb_strtolower(trim((string) $value));
        foreach (self::UNITS as $code => $names) {
            if (in_array($v, $names, true)) {
                return $code;
            }
        }

        return null;
    }

    /** Matrix of cell values from an xlsx / xls / csv file (first sheet). */
    public function readFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['csv', 'txt'], true)) {
            return $this->readText((string) file_get_contents($file->getRealPath()));
        }
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($file->getRealPath())->getSheet(0);

        return $sheet->toArray(null, true, false, false);
    }

    /** Matrix from pasted cells (tabs) or a CSV text (commas / semicolons). */
    public function readText(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace("\r", '', $text));
        $lines = array_values(array_filter(explode("\n", $text), fn ($l) => trim($l) !== ''));
        $sep = str_contains($lines[0] ?? '', "\t") ? "\t" : (substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',');

        return array_map(fn ($l) => $sep === "\t" ? explode("\t", $l) : str_getcsv($l, $sep), $lines);
    }

    /**
     * Check every row against the rules a manual BOQ line obeys, and against the project's current codes.
     * @return array{rows: array, valid: int, invalid: int, skipped: int, columns: array}
     */
    public function check(Product $project, array $matrix): array
    {
        $matrix = array_slice(array_values($matrix), 0, self::MAX_ROWS + 1);
        [$columns, $start] = $this->columns($matrix);
        $existing = BoqItem::where('product_id', $project->id)->whereNotNull('code')->pluck('code')->map(fn ($c) => mb_strtolower(trim($c)))->flip();
        $seen = [];
        $rows = [];
        $count = ['valid' => 0, 'invalid' => 0, 'skipped' => 0];
        for ($i = $start; $i < count($matrix); $i++) {
            $cells = array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) $matrix[$i]);
            $get = fn ($k) => isset($columns[$k]) ? ($cells[$columns[$k]] ?? null) : null;
            $raw = ['code' => $get('code'), 'description' => $get('description'), 'unit' => $get('unit'), 'quantity' => $get('quantity'), 'unit_rate' => $get('unit_rate')];
            if (collect($raw)->every(fn ($v) => $v === null || $v === '')) {
                continue;
            }
            $row = ['line' => $i + 1, 'code' => $raw['code'] === null ? null : Str::limit((string) $raw['code'], 60, ''), 'description' => (string) $raw['description'],
                'unit' => null, 'unit_raw' => (string) $raw['unit'], 'quantity' => null, 'unit_rate' => null, 'errors' => [], 'skipped' => false];

            // a section heading: text only
            if (filled($raw['description']) && blank($raw['unit']) && blank($raw['quantity']) && blank($raw['unit_rate'])) {
                $row['skipped'] = true;
                $count['skipped']++;
                $rows[] = $row;
                continue;
            }
            if (blank($raw['description'])) {
                $row['errors'][] = __('وصف البند مطلوب');
            } elseif (mb_strlen((string) $raw['description']) > 500) {
                $row['errors'][] = __('الوصف أطول من 500 حرف');
            }
            $row['unit'] = self::unitFrom((string) $raw['unit']);
            if (!$row['unit']) {
                $row['errors'][] = __('وحدة غير معروفة') . ': «' . $raw['unit'] . '»';
            }
            foreach (['quantity' => __('الكمية'), 'unit_rate' => __('سعر الوحدة')] as $k => $label) {
                $n = $this->number($raw[$k]);
                if ($n === null) {
                    $row['errors'][] = $label . ' ' . __('ليست رقما');
                } elseif ($n < 0) {
                    $row['errors'][] = $label . ' ' . __('لا تكون سالبة');
                } else {
                    $row[$k] = $n;
                }
            }
            if (filled($row['code'])) {
                $key = mb_strtolower(trim((string) $row['code']));
                if (mb_strlen((string) $row['code']) > 30) {
                    $row['errors'][] = __('رقم البند أطول من 30 حرفا');
                } elseif (isset($existing[$key])) {
                    $row['errors'][] = __('رقم البند موجود مسبقا في جدول الكميات');
                } elseif (isset($seen[$key])) {
                    $row['errors'][] = __('رقم البند مكرر في الملف (سطر') . ' ' . $seen[$key] . ')';
                }
                $seen[$key] ??= $row['line'];
            }
            $count[$row['errors'] ? 'invalid' : 'valid']++;
            $rows[] = $row;
        }

        return ['rows' => $rows, 'columns' => $columns] + $count;
    }

    /** Keep a checked preview for the import step (per user and project). */
    public function remember(int $userId, Product $project, array $result): string
    {
        $token = Str::random(24);
        Cache::put($this->key($userId, $project, $token), $result, now()->addHours(2));

        return $token;
    }

    public function recall(int $userId, Product $project, string $token): ?array
    {
        return Cache::get($this->key($userId, $project, $token));
    }

    public function forget(int $userId, Product $project, string $token): void
    {
        Cache::forget($this->key($userId, $project, $token));
    }

    /**
     * Create the lines. The rows are checked again against the BOQ as it is now (someone may have added a code since the
     * preview). With $onlyValid false a single invalid row stops everything.
     */
    public function import(Product $project, array $rows, bool $onlyValid): int
    {
        $matrix = [array_keys(self::HEADERS)];
        foreach ($rows as $r) {
            if ($r['skipped'] ?? false) {
                continue;
            }
            $matrix[] = [$r['code'], $r['description'], $r['unit_raw'], $r['quantity'] ?? 'x', $r['unit_rate'] ?? 'x'];
        }
        $checked = $this->check($project, $matrix);
        if ($checked['invalid'] > 0 && !$onlyValid) {
            throw new \DomainException(__('في الملف أسطر فيها أخطاء — صححها أو اختر استيراد الأسطر السليمة فقط') . ' (' . $checked['invalid'] . ')');
        }
        if ($checked['valid'] === 0) {
            throw new \DomainException(__('لا توجد أسطر سليمة للاستيراد'));
        }

        return DB::transaction(function () use ($project, $checked) {
            $sort = (int) BoqItem::where('product_id', $project->id)->max('sort');
            $n = 0;
            foreach ($checked['rows'] as $r) {
                if ($r['skipped'] || $r['errors']) {
                    continue;
                }
                $item = BoqItem::create([
                    'facility_id' => $project->facility_id, 'product_id' => $project->id, 'code' => filled($r['code']) ? (string) $r['code'] : null,
                    'unit' => $r['unit'], 'quantity' => $r['quantity'], 'unit_rate' => $r['unit_rate'], 'sort' => ++$sort,
                ]);
                $item->translations()->create(['locale' => app()->getLocale(), 'description' => $r['description']]);
                $n++;
            }

            return $n;
        });
    }

    /** [field => column index], first data row. */
    protected function columns(array $matrix): array
    {
        foreach (array_slice($matrix, 0, 15, true) as $i => $cells) {
            $found = [];
            foreach ((array) $cells as $c => $v) {
                $v = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $v)));
                foreach (self::HEADERS as $field => $names) {
                    if (!isset($found[$field]) && $v !== '' && in_array($v, $names, true)) {
                        $found[$field] = $c;
                        break;
                    }
                }
            }
            if (isset($found['description']) && (isset($found['quantity']) || isset($found['unit_rate']))) {
                return [$found, $i + 1];
            }
        }

        return [['code' => 0, 'description' => 1, 'unit' => 2, 'quantity' => 3, 'unit_rate' => 4], 0];
    }

    protected function number($v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = trim((string) $v);
        $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '', ',' => '', ' ' => '', "\u{00A0}" => '']);

        return $s !== '' && is_numeric($s) ? (float) $s : null;
    }

    protected function key(int $userId, Product $project, string $token): string
    {
        return 'boq-import:' . $userId . ':' . $project->id . ':' . $token;
    }
}
