<?php

namespace App\Support\DataImport;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Reads the first sheet of an .xlsx / .xls / .csv into [headers, rows keyed by sheet row number]. */
final class SheetReader
{
    public const MAX_ROWS = 20000;

    public static function read(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $grid = $ext === 'csv' || $ext === 'txt' ? self::csv($path) : self::spreadsheet($path, $ext);

        // header row = first non-empty row
        $headerRow = null;
        foreach ($grid as $n => $cells) {
            if (array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                $headerRow = $n;
                break;
            }
        }
        if ($headerRow === null) {
            throw new ImportException(__('الملف فارغ.'));
        }
        $headers = array_map(fn ($h) => trim(preg_replace('/\s+/u', ' ', (string) $h)), $grid[$headerRow]);
        $rows = [];
        foreach ($grid as $n => $cells) {
            if ($n <= $headerRow || !array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            $rows[$n] = array_slice(array_pad($cells, count($headers), null), 0, count($headers));
            if (count($rows) > self::MAX_ROWS) {
                throw new ImportException(__('الملف فيه أكثر من :n سطر؛ قسمه إلى ملفات أصغر.', ['n' => number_format(self::MAX_ROWS)]));
            }
        }
        if (!$rows) {
            throw new ImportException(__('لا توجد بيانات تحت سطر العناوين.'));
        }

        return [$headers, $rows];
    }

    /** @return array<int, array> sheet row number => cells */
    private static function spreadsheet(string $path, string $ext): array
    {
        if (!in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
            throw new ImportException(__('الصيغ المدعومة: xlsx وxls وcsv.'));
        }
        $reader = IOFactory::createReader(ucfirst($ext === 'ods' ? 'ods' : $ext));
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getSheet(0);
        $grid = [];
        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            foreach ($row->getCellIterator() as $cell) {
                $v = $cell->getValue();
                if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $v = $v->getPlainText();
                }
                $cells[] = $v;
            }
            $grid[$row->getRowIndex()] = $cells;
            if (count($grid) > self::MAX_ROWS + 50) {
                break;
            }
        }

        return $grid;
    }

    private static function csv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = (string) iconv('CP1256', 'UTF-8//IGNORE', $raw);   // Arabic Excel "CSV" default (mbstring has no CP1256)
        }
        $first = strtok($raw, "\n");
        $delims = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($delims);
        $d = array_key_first($delims);
        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $grid = [];
        $n = 0;
        while (($cells = fgetcsv($fh, 0, $d, '"', '')) !== false) {
            $grid[++$n] = $cells;
        }
        fclose($fh);

        return $grid;
    }

    /** Normalizes one cell by field type; returns [value, error|null]. */
    public static function cast($v, array $field): array
    {
        if (is_string($v)) {
            $v = trim(strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']));
        }
        if ($v === null || $v === '') {
            return [null, null];
        }
        switch ($field['type'] ?? 'string') {
            case 'number':
                if (is_numeric($v)) {
                    return [round((float) $v, 4), null];
                }
                $s = str_replace([',', ' ', 'SAR', 'ر.س', 'ريال'], '', (string) $v);
                if (preg_match('/^\((.+)\)$/', $s, $m)) {
                    $s = '-' . $m[1];
                }

                return is_numeric($s) ? [round((float) $s, 4), null] : [null, __('رقم غير صحيح: :v', ['v' => $v])];
            case 'date':
                if (is_numeric($v) && $v > 20000 && $v < 80000) {
                    return [ExcelDate::excelToDateTimeObject((float) $v)->format('Y-m-d'), null];
                }
                foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y', 'm/d/Y'] as $fmt) {
                    $d = \DateTime::createFromFormat('!' . $fmt, (string) $v);
                    $e = \DateTime::getLastErrors();
                    if ($d && (!$e || ($e['warning_count'] === 0 && $e['error_count'] === 0)) && (int) $d->format('Y') > 1900) {
                        return [$d->format('Y-m-d'), null];
                    }
                }

                return [null, __('تاريخ غير صحيح: :v (استخدم 2026-01-31)', ['v' => $v])];
            case 'bool':
                $s = mb_strtolower((string) $v);

                return [in_array($s, ['1', 'yes', 'true', 'y', 'نعم', 'x', '✓'], true), null];
            case 'enum':
                $s = mb_strtolower((string) $v);
                foreach ($field['values'] as $value => $aliases) {
                    if ($s === mb_strtolower($value) || in_array($s, array_map('mb_strtolower', $aliases), true)) {
                        return [$value, null];
                    }
                }

                return [null, __('قيمة غير معروفة: :v', ['v' => $v])];
            default:
                return [mb_substr(is_float($v) && floor($v) == $v ? (string) (int) $v : (string) $v, 0, 500), null];
        }
    }
}
