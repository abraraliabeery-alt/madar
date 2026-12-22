<?php

namespace App\Services;

use App\Models\FacilityWpsSetting;
use App\Models\PayrollRun;

/**
 * Builds the wage-protection (WPS) salary file of a payroll run, and lists what blocks it
 * (missing company settings, employees without a valid ID or IBAN).
 *
 * The columns are the fields Mudad's salary upload asks for (ID, name, bank, IBAN, basic, housing,
 * other earnings, deductions, net). The exact column order / header record differs between banks
 * and Mudad templates, so it is kept in one place (COLUMNS + header()) to adapt to the template the
 * company's bank gives. Nothing is sent anywhere: the file is downloaded and uploaded by the company.
 */
class WpsFileService
{
    /** SAMA bank codes: the two digits after the IBAN check digits. */
    public const BANKS = [
        '05' => 'Alinma Bank', '10' => 'Saudi National Bank', '15' => 'Bank AlBilad', '20' => 'Riyad Bank',
        '30' => 'Arab National Bank', '45' => 'Saudi Awwal Bank (SAB)', '55' => 'Banque Saudi Fransi',
        '60' => 'Bank AlJazira', '65' => 'Saudi Investment Bank', '80' => 'Al Rajhi Bank',
    ];

    public const COLUMNS = [
        'id_number' => 'Employee ID (Iqama / National ID)',
        'name' => 'Employee Name',
        'employee_number' => 'Employee Number',
        'bank_code' => 'Bank Code',
        'iban' => 'IBAN',
        'basic' => 'Basic Salary',
        'housing' => 'Housing Allowance',
        'other' => 'Other Earnings',
        'deductions' => 'Deductions',
        'net' => 'Net Salary',
        'period' => 'Salary Month',
    ];

    public static function bankCode(?string $iban): ?string
    {
        return $iban && preg_match('/^SA\d{2}(\d{2})/', strtoupper($iban), $m) ? $m[1] : null;
    }

    public static function bankName(?string $iban): ?string
    {
        $code = self::bankCode($iban);

        return $code ? (self::BANKS[$code] ?? null) : null;
    }

    /**
     * @return array{rows: array<int, array>, issues: array<int, string>, total: float, settings: FacilityWpsSetting}
     */
    public function build(PayrollRun $run): array
    {
        $run->loadMissing('items.employee.translations');
        $settings = FacilityWpsSetting::for((int) $run->facility_id);
        $issues = [];
        if (blank($settings->mol_establishment_number)) {
            $issues[] = __('رقم المنشأة في الموارد البشرية غير مسجل في إعدادات حماية الأجور');
        }
        if (blank($settings->iban) || !preg_match('/^SA\d{22}$/', (string) $settings->iban)) {
            $issues[] = __('آيبان حساب الشركة المصروف منه غير مسجل أو غير صحيح');
        }
        if (!in_array($run->status, ['approved', 'paid'], true)) {
            $issues[] = __('المسير لم يعتمد بعد');
        }

        $rows = [];
        $total = 0.0;
        foreach ($run->items as $item) {
            $e = $item->employee;
            $name = $e?->name ?? ('#' . $item->employee_id);
            $iban = strtoupper(str_replace(' ', '', (string) $e?->iban));
            if (!$e || !preg_match('/^[12]\d{9}$/', (string) $e->id_number)) {
                $issues[] = $name . ': ' . __('رقم الهوية / الإقامة غير صحيح (10 أرقام تبدأ بـ 1 أو 2)');
            }
            if (!preg_match('/^SA\d{22}$/', $iban)) {
                $issues[] = $name . ': ' . __('الآيبان غير مسجل أو غير صحيح');
            }
            $net = round((float) $item->net_salary, 2);
            if ($net <= 0) {
                continue;   // nothing to pay
            }
            $basic = round((float) $item->basic_salary, 2);
            $allowances = round((float) $item->allowances, 2);
            // housing is part of the allowances; the rest of the earnings (other allowances + overtime) are "other"
            // (pro-rated in the same proportion as the allowances themselves)
            $full = (float) ($e?->housing_allowance ?? 0) + (float) ($e?->transport_allowance ?? 0) + (float) ($e?->other_allowance ?? 0);
            $housing = $full > 0 ? round($allowances * (float) $e->housing_allowance / $full, 2) : 0.0;
            $other = round($allowances - $housing + (float) $item->overtime, 2);
            $deductions = round($basic + $housing + $other - $net, 2);
            $rows[] = [
                'id_number' => (string) $e?->id_number,
                'name' => $name,
                'employee_number' => (string) $e?->employee_number,
                'bank_code' => self::bankCode($iban) ?? '',
                'iban' => $iban,
                'basic' => number_format($basic, 2, '.', ''),
                'housing' => number_format($housing, 2, '.', ''),
                'other' => number_format($other, 2, '.', ''),
                'deductions' => number_format($deductions, 2, '.', ''),
                'net' => number_format($net, 2, '.', ''),
                'period' => $run->period,
            ];
            $total += $net;
        }

        return ['rows' => $rows, 'issues' => array_values(array_unique($issues)), 'total' => round($total, 2), 'settings' => $settings];
    }

    /** The header record: who pays, from which account, for which month, how many and how much. */
    public function header(PayrollRun $run, FacilityWpsSetting $settings, array $rows, float $total): array
    {
        return [
            ['Establishment Number', $settings->mol_establishment_number],
            ['Mudad Establishment ID', $settings->mudad_establishment_id],
            ['CR Number', $settings->cr_number],
            ['Payer Bank', $settings->bank_name ?: self::bankName($settings->iban)],
            ['Payer IBAN', $settings->iban],
            ['Salary Month', $run->period],
            ['Employees', count($rows)],
            ['Total Net', number_format($total, 2, '.', '')],
        ];
    }

    /** CSV text (UTF-8 with BOM so Excel shows Arabic names). */
    public function csv(PayrollRun $run): string
    {
        ['rows' => $rows, 'total' => $total, 'settings' => $settings] = $this->build($run);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($this->header($run, $settings, $rows, $total) as $line) {
            fputcsv($out, $line);
        }
        fputcsv($out, []);
        fputcsv($out, array_values(self::COLUMNS));
        foreach ($rows as $r) {
            fputcsv($out, array_map(fn ($k) => $r[$k], array_keys(self::COLUMNS)));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
