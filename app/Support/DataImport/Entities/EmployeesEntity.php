<?php

namespace App\Support\DataImport\Entities;

use App\Models\Employee;
use App\Models\EmployeeTranslation;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;

/** Employees without login accounts; HR creates the account the first time the employee is saved there. */
class EmployeesEntity extends ImportEntity
{
    public function key(): string
    {
        return 'employees';
    }

    public function label(): string
    {
        return __('الموظفون');
    }

    public function fields(): array
    {
        return [
            'name' => ['label' => __('الاسم'), 'required' => true, 'type' => 'string', 'aliases' => ['name', 'الاسم', 'اسم الموظف', 'employee'], 'example' => 'محمد العتيبي'],
            'employee_number' => ['label' => __('الرقم الوظيفي'), 'required' => false, 'type' => 'string', 'aliases' => ['employee number', 'emp no', 'الرقم الوظيفي'], 'example' => 'E-001'],
            'job_title' => ['label' => __('المسمى الوظيفي'), 'required' => false, 'type' => 'string', 'aliases' => ['job title', 'title', 'المسمى', 'الوظيفة'], 'example' => 'مهندس موقع'],
            'id_type' => ['label' => __('نوع الهوية'), 'required' => false, 'type' => 'enum', 'values' => ['iqama' => ['إقامة', 'اقامة', 'resident'], 'national_id' => ['هوية وطنية', 'هوية', 'سعودي', 'national id']], 'aliases' => ['id type', 'نوع الهوية'], 'example' => 'إقامة'],
            'id_number' => ['label' => __('رقم الهوية/الإقامة'), 'required' => false, 'type' => 'string', 'aliases' => ['id number', 'iqama', 'رقم الإقامة', 'رقم الهوية'], 'example' => '2123456789'],
            'id_expiry' => ['label' => __('انتهاء الهوية'), 'required' => false, 'type' => 'date', 'aliases' => ['id expiry', 'انتهاء الإقامة'], 'example' => '2027-05-01'],
            'nationality' => ['label' => __('الجنسية (رمز دولة من حرفين)'), 'required' => false, 'type' => 'string', 'aliases' => ['nationality', 'الجنسية'], 'example' => 'EG'],
            'phone' => ['label' => __('الجوال'), 'required' => false, 'type' => 'string', 'aliases' => ['phone', 'mobile', 'الجوال'], 'example' => '0551234567'],
            'hire_date' => ['label' => __('تاريخ المباشرة'), 'required' => false, 'type' => 'date', 'aliases' => ['hire date', 'join date', 'تاريخ التعيين', 'تاريخ المباشرة'], 'example' => '2024-03-01'],
            'contract_type' => ['label' => __('نوع العقد'), 'required' => false, 'type' => 'enum', 'values' => ['limited' => ['محدد', 'محدد المدة'], 'unlimited' => ['غير محدد', 'غير محدد المدة']], 'aliases' => ['contract type', 'نوع العقد'], 'example' => 'محدد'],
            'basic_salary' => ['label' => __('الراتب الأساسي'), 'required' => true, 'type' => 'number', 'aliases' => ['basic salary', 'salary', 'الراتب', 'الراتب الأساسي'], 'example' => '6000'],
            'housing_allowance' => ['label' => __('بدل السكن'), 'required' => false, 'type' => 'number', 'aliases' => ['housing', 'بدل السكن'], 'example' => '1500'],
            'transport_allowance' => ['label' => __('بدل النقل'), 'required' => false, 'type' => 'number', 'aliases' => ['transport', 'بدل النقل', 'بدل المواصلات'], 'example' => '600'],
            'other_allowance' => ['label' => __('بدلات أخرى'), 'required' => false, 'type' => 'number', 'aliases' => ['other allowance', 'بدلات أخرى'], 'example' => '0'],
            'bank_name' => ['label' => __('البنك'), 'required' => false, 'type' => 'string', 'aliases' => ['bank', 'البنك'], 'example' => 'الراجحي'],
            'iban' => ['label' => 'IBAN', 'required' => false, 'type' => 'string', 'aliases' => ['iban', 'الآيبان'], 'example' => 'SA0380000000608010167519'],
        ];
    }

    public function notes(): string
    {
        return __('لا ينشأ حساب دخول للموظف أثناء الاستيراد؛ ينشأ تلقائيا أول مرة تحفظ ملفه من شاشة الموارد البشرية.');
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $numbers = Employee::where('facility_id', $ctx->fid())->whereNotNull('employee_number')->pluck('employee_number')->map(fn ($v) => mb_strtolower($v))->flip();
        $ids = Employee::where('facility_id', $ctx->fid())->whereNotNull('id_number')->pluck('id_number')->flip();
        $errors = [];
        foreach ($rows as $n => $r) {
            if ($r['employee_number'] !== null && isset($numbers[mb_strtolower($r['employee_number'])])) {
                $errors[$n][] = __('الرقم الوظيفي :v مستخدم.', ['v' => $r['employee_number']]);
            }
            if ($r['id_number'] !== null && isset($ids[$r['id_number']])) {
                $errors[$n][] = __('رقم الهوية :v مسجل لموظف آخر.', ['v' => $r['id_number']]);
            }
            if ($r['id_number'] !== null && !preg_match('/^[12]\d{9}$/', $r['id_number'])) {
                $errors[$n][] = __('رقم الهوية/الإقامة 10 أرقام يبدأ بـ 1 أو 2.');
            }
            if ($r['nationality'] !== null && !preg_match('/^[A-Za-z]{2}$/', $r['nationality'])) {
                $errors[$n][] = __('الجنسية رمز من حرفين مثل SA أو EG.');
            }
            if ($r['iban'] !== null && !preg_match('/^SA\d{22}$/', str_replace(' ', '', strtoupper($r['iban'])))) {
                $errors[$n][] = __('IBAN سعودي: SA و22 رقما.');
            }
            foreach (['basic_salary', 'housing_allowance', 'transport_allowance', 'other_allowance'] as $k) {
                if (($r[$k] ?? 0) < 0) {
                    $errors[$n][] = __('المبالغ لا تكون سالبة.');
                }
            }
        }

        return self::merge($errors, $this->duplicatesInFile($rows, 'employee_number', __('الرقم الوظيفي')), $this->duplicatesInFile($rows, 'id_number', __('رقم الهوية')));
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $locale = app()->getLocale();
        foreach ($rows as $r) {
            $e = Employee::create([
                'facility_id' => $ctx->fid(), 'employee_number' => $r['employee_number'], 'phone' => $r['phone'],
                'nationality' => $r['nationality'] ? strtoupper($r['nationality']) : null,
                'id_type' => $r['id_type'] ?? (str_starts_with((string) $r['id_number'], '1') ? 'national_id' : 'iqama'),
                'id_number' => $r['id_number'], 'id_expiry' => $r['id_expiry'], 'hire_date' => $r['hire_date'],
                'contract_type' => $r['contract_type'] ?? 'limited', 'status' => 'active',
                'basic_salary' => $r['basic_salary'], 'housing_allowance' => $r['housing_allowance'] ?? 0,
                'transport_allowance' => $r['transport_allowance'] ?? 0, 'other_allowance' => $r['other_allowance'] ?? 0,
                'bank_name' => $r['bank_name'], 'iban' => $r['iban'] ? str_replace(' ', '', strtoupper($r['iban'])) : null,
            ]);
            EmployeeTranslation::create(['employee_id' => $e->id, 'locale' => $locale, 'name' => $r['name'], 'job_title' => $r['job_title']]);
            $ctx->track('employees', $e->id);
        }

        return ['created' => count($rows)];
    }
}
