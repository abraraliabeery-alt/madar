<?php

namespace App\Support\DataImport\Entities;

use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\DataImport\ImportContext;
use App\Support\DataImport\ImportEntity;
use Illuminate\Support\Facades\DB;

/** Customers (stored as the company's clients / tenants) and suppliers share one layout. */
class PartiesEntity extends ImportEntity
{
    public function __construct(private string $kind)
    {
    }

    public function key(): string
    {
        return $this->kind;
    }

    public function label(): string
    {
        return $this->kind === 'customers' ? __('العملاء') : __('الموردون');
    }

    public function fields(): array
    {
        $f = [
            'name' => ['label' => __('الاسم'), 'required' => true, 'type' => 'string', 'aliases' => ['name', 'الاسم', 'اسم العميل', 'اسم المورد', 'customer', 'supplier', 'vendor'], 'example' => $this->kind === 'customers' ? 'شركة البناء المتحدة' : 'مؤسسة الحديد الحديث'],
            'vat_number' => ['label' => __('الرقم الضريبي'), 'required' => false, 'type' => 'string', 'aliases' => ['vat', 'vat number', 'tax number', 'الرقم الضريبي'], 'example' => '310123456700003'],
            'cr_number' => ['label' => __('السجل التجاري'), 'required' => false, 'type' => 'string', 'aliases' => ['cr', 'cr number', 'commercial registration', 'السجل التجاري', 'رقم السجل'], 'example' => '1010123456'],
            'phone' => ['label' => __('الجوال'), 'required' => false, 'type' => 'string', 'aliases' => ['phone', 'mobile', 'الجوال', 'الهاتف'], 'example' => '0501234567'],
            'email' => ['label' => __('البريد'), 'required' => false, 'type' => 'string', 'aliases' => ['email', 'e-mail', 'البريد', 'البريد الإلكتروني'], 'example' => 'info@example.sa'],
            'contact_person' => ['label' => __('الشخص المسؤول'), 'required' => false, 'type' => 'string', 'aliases' => ['contact', 'contact person', 'المسؤول'], 'example' => 'أحمد'],
            'address' => ['label' => __('العنوان'), 'required' => false, 'type' => 'string', 'aliases' => ['address', 'العنوان'], 'example' => 'الرياض'],
        ];
        if ($this->kind === 'suppliers') {
            $f['category'] = ['label' => __('التصنيف'), 'required' => false, 'type' => 'string', 'aliases' => ['category', 'التصنيف', 'النشاط'], 'example' => 'حديد'];
            $f['iban'] = ['label' => 'IBAN', 'required' => false, 'type' => 'string', 'aliases' => ['iban', 'الآيبان', 'رقم الآيبان'], 'example' => 'SA0380000000608010167519'];
            $f['payment_terms_days'] = ['label' => __('مدة السداد (يوم)'), 'required' => false, 'type' => 'number', 'aliases' => ['payment terms', 'مدة السداد'], 'example' => '30'];
        } else {
            $f['national_id'] = ['label' => __('رقم الهوية'), 'required' => false, 'type' => 'string', 'aliases' => ['national id', 'id number', 'رقم الهوية'], 'example' => ''];
        }

        return $f;
    }

    private function existingNames(ImportContext $ctx): array
    {
        if ($this->kind === 'suppliers') {
            return Supplier::where('facility_id', $ctx->fid())->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->flip()->all();
        }

        return DB::table('tenant_translations as t')->join('tenants as x', 'x.id', '=', 't.tenant_id')->where('x.facility_id', $ctx->fid())->whereNull('x.deleted_at')
            ->pluck('t.name')->map(fn ($n) => mb_strtolower(trim($n)))->flip()->all();
    }

    public function validate(array $rows, ImportContext $ctx): array
    {
        $existing = $this->existingNames($ctx);
        $errors = [];
        foreach ($rows as $n => $r) {
            if ($r['name'] !== null && isset($existing[mb_strtolower(trim($r['name']))])) {
                $errors[$n][] = __('«:n» موجود مسبقا.', ['n' => $r['name']]);
            }
            if ($r['vat_number'] !== null && !preg_match('/^3\d{13}3$/', $r['vat_number'])) {
                $errors[$n][] = __('الرقم الضريبي 15 رقما يبدأ وينتهي بـ 3.');
            }
            if ($r['cr_number'] !== null && !preg_match('/^\d{10}$/', $r['cr_number'])) {
                $errors[$n][] = __('السجل التجاري 10 أرقام.');
            }
            if ($r['email'] !== null && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[$n][] = __('البريد غير صحيح.');
            }
            if (isset($r['iban']) && $r['iban'] !== null && !preg_match('/^SA\d{22}$/', str_replace(' ', '', strtoupper($r['iban'])))) {
                $errors[$n][] = __('IBAN سعودي: SA و22 رقما.');
            }
        }

        return self::merge($errors, $this->duplicatesInFile($rows, 'name', __('الاسم')), $this->duplicatesInFile($rows, 'vat_number', __('الرقم الضريبي')));
    }

    public function commit(array $rows, ImportContext $ctx): array
    {
        $locale = app()->getLocale();
        foreach ($rows as $r) {
            if ($this->kind === 'suppliers') {
                $s = Supplier::create([
                    'facility_id' => $ctx->fid(), 'name' => $r['name'], 'category' => $r['category'], 'contact_person' => $r['contact_person'],
                    'phone' => $r['phone'], 'email' => $r['email'], 'vat_number' => $r['vat_number'], 'cr_number' => $r['cr_number'],
                    'iban' => $r['iban'] ? str_replace(' ', '', strtoupper($r['iban'])) : null, 'address' => $r['address'],
                    'payment_terms_days' => $r['payment_terms_days'] !== null ? (int) $r['payment_terms_days'] : null, 'is_active' => true,
                ]);
                $ctx->track('suppliers', $s->id);
            } else {
                $t = new Tenant();
                $t->forceFill([
                    'facility_id' => $ctx->fid(), 'phone' => $r['phone'], 'email' => $r['email'], 'national_id' => $r['national_id'],
                    'vat_number' => $r['vat_number'], 'cr_number' => $r['cr_number'], 'is_company' => $r['cr_number'] !== null || $r['vat_number'] !== null,
                    'contact_person' => $r['contact_person'], 'address' => $r['address'], 'is_active' => true,
                ])->save();
                DB::table('tenant_translations')->insert(['tenant_id' => $t->id, 'locale' => $locale, 'name' => $r['name']]);
                $ctx->track('tenants', $t->id);
            }
        }

        return ['created' => count($rows)];
    }
}
