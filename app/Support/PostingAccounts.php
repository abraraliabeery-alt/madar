<?php

namespace App\Support;

use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ربط الحسابات — which account each automatic posting goes to, per company.
 *
 * Every automatic posting in the app names a PURPOSE through its default account code
 * (e.g. 2110 = output VAT). A company can map any purpose to an account of its own chart
 * in the "posting accounts" screen; with no mapping the default code is used as before,
 * so existing companies keep posting exactly where they did.
 *
 * Lookups go through ChartOfAccount::forCode() / ensure(), which ask this class first.
 */
class PostingAccounts
{
    /**
     * purpose => [default code, Arabic label, English label, allowed account types, group].
     * The default code is the key the posting code uses; the label is what the screen shows.
     */
    public const PURPOSES = [
        // cash, receivables, payables
        'cash' => ['1100', 'الصندوق (النقدية)', 'Cash on hand', ['asset'], 'cash'],
        'bank' => ['1200', 'البنك الرئيسي', 'Main bank account', ['asset'], 'cash'],
        'receivables' => ['1300', 'ذمم العملاء', 'Accounts receivable', ['asset'], 'receivables'],
        'retention_receivable' => ['1310', 'ضمان محتجز لدى العملاء', 'Retention receivable', ['asset'], 'receivables'],
        'contract_assets' => ['1320', 'أعمال منفذة لم تفوتر (أصول العقود)', 'Contract assets — unbilled work', ['asset'], 'receivables'],
        'property_buyers' => ['1330', 'ذمم مشتري الوحدات العقارية', 'Property buyers receivable', ['asset'], 'real_estate'],
        'offplan_assets' => ['1340', 'أصول عقود بيع على الخارطة', 'Off-plan contract assets', ['asset'], 'real_estate'],
        'due_from_group' => ['1350', 'مستحق من شركات المجموعة', 'Due from group companies', ['asset'], 'group'],
        'rett_refundable' => ['1360', 'ضريبة تصرفات عقارية مستردة', 'RETT refundable', ['asset'], 'tax'],
        'employee_advances' => ['1180', 'سلف الموظفين', 'Employee advances', ['asset'], 'payroll'],
        'land_for_development' => ['1410', 'أراض محتفظ بها للتطوير', 'Land held for development', ['asset'], 'real_estate'],
        'inventory' => ['1500', 'المخزون', 'Inventory', ['asset'], 'inventory'],
        'properties_under_development' => ['1420', 'عقارات قيد التطوير', 'Properties under development', ['asset'], 'real_estate'],
        'completed_properties' => ['1430', 'وحدات عقارية جاهزة للبيع', 'Completed properties held for sale', ['asset'], 'real_estate'],
        'accumulated_depreciation' => ['1590', 'مجمع إهلاك الأصول الثابتة', 'Accumulated depreciation', ['asset'], 'assets'],
        'payables' => ['2100', 'الذمم الدائنة (الموردون)', 'Accounts payable', ['liability'], 'payables'],
        'client_advances' => ['2130', 'دفعات مقدمة من العملاء', 'Advance payments from clients', ['liability'], 'payables'],
        'contract_liabilities' => ['2140', 'التزامات العقود (فواتير تتجاوز المنفذ)', 'Contract liabilities', ['liability'], 'payables'],
        'contract_loss_provision' => ['2150', 'مخصص خسائر العقود', 'Provision for contract losses', ['liability'], 'payables'],
        'buyer_advances' => ['2180', 'دفعات مقدمة من مشتري الوحدات', 'Buyer advances', ['liability'], 'real_estate'],
        'accrued_finance' => ['2190', 'فوائد تمويل مستحقة', 'Accrued finance charges', ['liability'], 'financing'],
        'rett_payable' => ['2195', 'ضريبة التصرفات العقارية المستحقة', 'RETT payable', ['liability'], 'tax'],
        'salaries_payable' => ['2210', 'رواتب مستحقة', 'Salaries payable', ['liability'], 'payroll'],
        'gosi_payable' => ['2220', 'التأمينات الاجتماعية المستحقة', 'GOSI payable', ['liability'], 'payroll'],
        'due_to_group' => ['2230', 'مستحق لشركات المجموعة', 'Due to group companies', ['liability'], 'group'],
        'commission_payable' => ['2240', 'عمولات مستحقة للمنصة', 'Platform commissions payable', ['liability'], 'payables'],
        'zakat_payable' => ['2250', 'الزكاة المستحقة', 'Zakat payable', ['liability'], 'tax'],
        'wht_payable' => ['2260', 'ضريبة الاستقطاع المستحقة', 'Withholding tax payable', ['liability'], 'tax'],
        'project_loans' => ['2510', 'قروض تمويل المشاريع', 'Project finance loans', ['liability'], 'financing'],
        'eos_provision' => ['2520', 'مخصص مكافأة نهاية الخدمة', 'End-of-service provision', ['liability'], 'payroll'],
        // tax
        'vat_input' => ['1140', 'ضريبة القيمة المضافة — المدخلات', 'Input VAT recoverable', ['asset'], 'tax'],
        'vat_output' => ['2110', 'ضريبة القيمة المضافة — المخرجات', 'Output VAT payable', ['liability'], 'tax'],
        // equity
        'statutory_reserve' => ['3150', 'الاحتياطي النظامي', 'Statutory reserve', ['equity'], 'equity'],
        'retained_earnings' => ['3200', 'الأرباح المبقاة', 'Retained earnings', ['equity'], 'equity'],
        'income_summary' => ['3300', 'ملخص الدخل (أرباح العام)', 'Income summary', ['equity'], 'equity'],
        'opening_equity' => ['3900', 'حساب وسيط للأرصدة الافتتاحية', 'Opening balance equity', ['equity'], 'equity'],
        // revenue
        'sales_revenue' => ['4100', 'إيرادات المبيعات (عام)', 'Sales revenue', ['revenue'], 'revenue'],
        'contract_revenue' => ['4300', 'إيرادات عقود المقاولات', 'Contract revenue', ['revenue'], 'revenue'],
        'property_sales_revenue' => ['4400', 'إيرادات بيع وحدات عقارية', 'Property sales revenue', ['revenue'], 'real_estate'],
        'disposal_gain' => ['4910', 'أرباح بيع أصول ثابتة', 'Gain on disposal', ['revenue'], 'assets'],
        'group_revenue' => ['4920', 'إيرادات من شركات المجموعة', 'Revenue from group companies', ['revenue'], 'group'],
        'cancellation_income' => ['4960', 'إيرادات غرامات إلغاء عقود الوحدات', 'Unit cancellation charges', ['revenue'], 'real_estate'],
        // costs & expenses
        'general_cost' => ['5100', 'التكاليف والمصروفات (عام)', 'General costs', ['expense', 'cost_of_sales'], 'costs'],
        'materials_cost' => ['5200', 'تكلفة المواد', 'Materials cost', ['expense', 'cost_of_sales'], 'costs'],
        'labour_cost' => ['5300', 'تكلفة العمالة', 'Labour cost', ['expense', 'cost_of_sales'], 'costs'],
        'eos_expense' => ['5320', 'مصروف مكافأة نهاية الخدمة', 'End-of-service expense', ['expense', 'cost_of_sales'], 'payroll'],
        'gosi_expense' => ['5330', 'حصة المنشأة في التأمينات', 'Employer GOSI', ['expense', 'cost_of_sales'], 'payroll'],
        'subcontract_cost' => ['5400', 'تكلفة مقاولي الباطن', 'Subcontractors cost', ['expense', 'cost_of_sales'], 'costs'],
        'equipment_cost' => ['5500', 'تكلفة المعدات', 'Equipment cost', ['expense', 'cost_of_sales'], 'costs'],
        'overheads' => ['5600', 'مصروفات عمومية وإدارية', 'General & administrative', ['expense', 'cost_of_sales'], 'costs'],
        'finance_costs' => ['5670', 'تكاليف تمويل', 'Finance costs', ['expense', 'cost_of_sales'], 'financing'],
        'rett_expense' => ['5680', 'ضريبة تصرفات عقارية يتحملها البائع', 'RETT borne by seller', ['expense', 'cost_of_sales'], 'tax'],
        'commission_expense' => ['5690', 'عمولات المنصة', 'Platform commissions', ['expense', 'cost_of_sales'], 'costs'],
        'contract_losses' => ['5700', 'خسائر متوقعة على العقود', 'Expected contract losses', ['expense', 'cost_of_sales'], 'costs'],
        'depreciation_expense' => ['5750', 'مصروف الإهلاك', 'Depreciation expense', ['expense', 'cost_of_sales'], 'assets'],
        'other_direct_cost' => ['5800', 'تكاليف مباشرة أخرى للمشاريع', 'Other direct project costs', ['expense', 'cost_of_sales'], 'costs'],
        'cost_of_properties_sold' => ['5810', 'تكلفة الوحدات العقارية المباعة', 'Cost of properties sold', ['expense', 'cost_of_sales'], 'real_estate'],
        'disposal_loss' => ['5910', 'خسائر استبعاد أصول ثابتة', 'Loss on disposal', ['expense', 'cost_of_sales'], 'assets'],
        'group_costs' => ['5920', 'تكاليف من شركات المجموعة', 'Costs from group companies', ['expense', 'cost_of_sales'], 'group'],
        'zakat_expense' => ['5950', 'مصروف الزكاة', 'Zakat expense', ['expense'], 'tax'],
    ];

    public const GROUPS = [
        'cash' => 'النقدية والبنوك', 'receivables' => 'الذمم المدينة', 'payables' => 'الذمم الدائنة والالتزامات',
        'tax' => 'الضرائب والزكاة', 'payroll' => 'الرواتب والتأمينات', 'equity' => 'حقوق الملكية',
        'revenue' => 'الإيرادات', 'costs' => 'التكاليف والمصروفات', 'assets' => 'الأصول الثابتة',
        'inventory' => 'المخزون',
        'financing' => 'التمويل', 'real_estate' => 'التطوير العقاري', 'group' => 'شركات المجموعة',
    ];

    /** Per-request cache: facility => [default code => mapped account id]. */
    private static array $cache = [];

    public static function flush(?int $facilityId = null): void
    {
        if ($facilityId === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$facilityId]);
        }
    }

    public static function purposeForCode(string $code): ?string
    {
        static $byCode = null;
        $byCode ??= collect(self::PURPOSES)->mapWithKeys(fn ($p, $k) => [$p[0] => $k])->all();

        return $byCode[$code] ?? null;
    }

    public static function defaultCode(string $purpose): string
    {
        return self::PURPOSES[$purpose][0];
    }

    /** default code => mapped account id, for one company. */
    public static function mapFor(int $facilityId): array
    {
        if (!array_key_exists($facilityId, self::$cache)) {
            self::$cache[$facilityId] = [];
            if (Schema::hasTable('posting_accounts')) {
                foreach (DB::table('posting_accounts')->where('facility_id', $facilityId)->whereNotNull('account_id')->get(['purpose', 'account_id']) as $row) {
                    if (isset(self::PURPOSES[$row->purpose])) {
                        self::$cache[$facilityId][self::PURPOSES[$row->purpose][0]] = (int) $row->account_id;
                    }
                }
            }
        }

        return self::$cache[$facilityId];
    }

    /** The mapped account for a default code, or null when the company keeps the default. */
    public static function mappedAccount(int $facilityId, string $code): ?ChartOfAccount
    {
        $id = self::mapFor($facilityId)[$code] ?? null;
        if (!$id) {
            return null;
        }

        return ChartOfAccount::where('facility_id', $facilityId)->whereKey($id)->first();
    }

    /** Effective account code for a default code (the mapped account's code, or the default). */
    public static function code(int $facilityId, string $code): string
    {
        return self::mappedAccount($facilityId, $code)?->account_code ?? $code;
    }

    /** Account id for a purpose key, creating the default account only when nothing is mapped. */
    public static function id(int $facilityId, string $purpose): ?int
    {
        return ChartOfAccount::forCode($facilityId, self::defaultCode($purpose))?->id;
    }

    public static function set(int $facilityId, string $purpose, ?int $accountId): void
    {
        abort_unless(isset(self::PURPOSES[$purpose]), 422);
        if ($accountId === null) {
            DB::table('posting_accounts')->where('facility_id', $facilityId)->where('purpose', $purpose)->delete();
        } else {
            DB::table('posting_accounts')->updateOrInsert(
                ['facility_id' => $facilityId, 'purpose' => $purpose],
                ['account_id' => $accountId, 'updated_at' => now(), 'created_at' => now()]
            );
        }
        self::flush($facilityId);
    }

    /** Account codes that automatic postings use for this company (defaults and mapped). */
    public static function usedCodes(int $facilityId): array
    {
        $mapped = ChartOfAccount::where('facility_id', $facilityId)->whereIn('id', array_values(self::mapFor($facilityId)))->pluck('account_code')->all();

        return array_values(array_unique(array_merge(array_column(self::PURPOSES, 0), $mapped)));
    }

    // ================================================================= cash & bank accounts

    /** Ids of the accounts the company marked as cash/bank; null when it never chose (use the code pattern). */
    public static function cashAccountIds(int $facilityId): ?array
    {
        if (!Schema::hasTable('posting_accounts')) {
            return null;
        }
        $rows = DB::table('posting_accounts')->where('facility_id', $facilityId)->where('purpose', 'like', 'cash_list:%')->pluck('account_id');

        return $rows->isEmpty() ? null : $rows->map(fn ($id) => (int) $id)->all();
    }

    public static function setCashAccounts(int $facilityId, array $accountIds): void
    {
        DB::transaction(function () use ($facilityId, $accountIds) {
            DB::table('posting_accounts')->where('facility_id', $facilityId)->where('purpose', 'like', 'cash_list:%')->delete();
            foreach (array_unique(array_map('intval', $accountIds)) as $id) {
                DB::table('posting_accounts')->insert(['facility_id' => $facilityId, 'purpose' => 'cash_list:' . $id, 'account_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        self::flush($facilityId);
    }
}
