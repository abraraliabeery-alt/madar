<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\Employee;
use App\Models\PayrollRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrPayrollTest extends TestCase
{
    use RefreshDatabase;

    private function makeEmployee(int $facilityId, array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'facility_id' => $facilityId,
            'nationality' => 'SA',
            'basic_salary' => 10000,
            'housing_allowance' => 2000,
            'transport_allowance' => 500,
            'other_allowance' => 0,
            'hire_date' => '2024-01-01',
            'status' => 'active',
        ], $overrides));
    }

    private function setupFacilityWithEmployee(array $overrides = []): array
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $employee = $this->makeEmployee($facility->id, $overrides);

        return [$user, $facility, $employee];
    }

    // GOSI: السعودي يخصم 9.75% من (الأساسي + السكن)
    public function test_saudi_employee_has_gosi_deduction(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee();

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();

        // 9.75% of (10000 + 2000) = 1170
        $this->assertEquals(1170.0, (float) $item->other_deductions);
        // net = 10000 + 2500 - 1170 = 11330
        $this->assertEquals(11330.0, (float) $item->net_salary);
    }

    // غير السعودي لا يخصم منه GOSI
    public function test_non_saudi_employee_has_no_gosi(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee(['nationality' => 'IN']);

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();

        $this->assertEquals(0.0, (float) $item->other_deductions);
        $this->assertEquals(12500.0, (float) $item->net_salary);
    }

    // التعيين منتصف الشهر يحسب بالأيام الفعلية
    public function test_mid_month_hire_is_prorated(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee(['hire_date' => '2025-04-16']);

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();

        // April has 30 days; Apr 16..30 = 15 days → ratio 0.5
        $this->assertEquals(5000.0, (float) $item->basic_salary);
        // housing+transport+other = 2500 → 1250
        $this->assertEquals(1250.0, (float) $item->allowances);
        // GOSI on prorated: 9.75% of (5000 + 1000 housing prorated) = 585
        $this->assertEquals(585.0, (float) $item->other_deductions);
        // net = 5000 + 1250 - 585 = 5665
        $this->assertEquals(5665.0, (float) $item->net_salary);
    }

    // الإنهاء منتصف الشهر يحسب بالأيام الفعلية
    public function test_mid_month_termination_is_prorated(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee([
            'status' => 'terminated',
            'termination_date' => '2025-04-15',
        ]);

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();

        // Apr 1..15 = 15 days → ratio 0.5
        $this->assertEquals(5000.0, (float) $item->basic_salary);
    }

    // صرف المسير يولد قيدا متوازنا مرة واحدة فقط
    public function test_paid_payroll_posts_balanced_entries_once(): void
    {
        [$user, $facility] = $this->setupFacilityWithEmployee();

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();

        $this->actingAs($user)->patch(route('facility.hr.payroll.status', $run), ['status' => 'approved']);
        $this->actingAs($user)->patch(route('facility.hr.payroll.status', $run), ['status' => 'paid']);

        $entries = AccountingEntry::where('reference_type', 'payroll')->where('reference_id', $run->id)->with('account')->get();
        $this->assertGreaterThanOrEqual(2, $entries->count());
        $this->assertCount(1, $entries->pluck('journal_entry_id')->unique());

        $debit = (float) $entries->where('entry_type', 'debit')->sum('amount');
        $credit = (float) $entries->where('entry_type', 'credit')->sum('amount');
        $this->assertEquals(round($debit, 2), round($credit, 2));
        // the bank pays the net; gross cost + employer GOSI are the expense
        $this->assertEquals((float) $run->fresh()->total_net, (float) $entries->where('entry_type', 'credit')->filter(fn ($e) => $e->account?->account_code === '1200')->sum('amount'));

        // hitting paid again must not duplicate the posting
        $count = $entries->count();
        $this->actingAs($user)->patch(route('facility.hr.payroll.status', $run), ['status' => 'paid']);
        $this->assertEquals($count, AccountingEntry::where('reference_type', 'payroll')->where('reference_id', $run->id)->count());
    }

    // السلفة تخصم أقساطا شهرية حتى تنتهي، والقسط لا يتجاوز المتبقي
    public function test_advance_is_deducted_monthly_until_settled(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee(['nationality' => 'IN']);

        $this->actingAs($user)->post(route('facility.hr.employees.advances.store', $employee), [
            'amount' => 2500,
            'monthly_deduction' => 1000,
        ]);
        $advance = \App\Models\EmployeeAdvance::where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(2500.0, (float) $advance->remaining);

        // month 1: deducts full instalment
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(1000.0, (float) $item->other_deductions);
        $this->assertEquals(11500.0, (float) $item->net_salary); // 12500 - 1000
        $this->assertEquals(1500.0, (float) $advance->fresh()->remaining);

        // month 2: another instalment
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-05']);
        $this->assertEquals(500.0, (float) $advance->fresh()->remaining);

        // month 3: capped at remaining 500 and marked settled
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-06']);
        $run3 = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-06')->firstOrFail();
        $item3 = $run3->items()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(500.0, (float) $item3->other_deductions);
        $this->assertEquals('settled', $advance->fresh()->status);

        // month 4: settled advance no longer deducts
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-07']);
        $run4 = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-07')->firstOrFail();
        $item4 = $run4->items()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(0.0, (float) $item4->other_deductions);
    }

    // إعادة احتساب المسودة لا تخصم السلفة مرتين
    public function test_regenerating_draft_does_not_double_deduct_advance(): void
    {
        [$user, $facility, $employee] = $this->setupFacilityWithEmployee(['nationality' => 'IN']);

        $this->actingAs($user)->post(route('facility.hr.employees.advances.store', $employee), [
            'amount' => 3000,
            'monthly_deduction' => 1000,
        ]);
        $advance = \App\Models\EmployeeAdvance::where('employee_id', $employee->id)->firstOrFail();

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $this->assertEquals(2000.0, (float) $advance->fresh()->remaining);

        // regenerate the same draft — must reverse then re-apply, not deduct again
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $this->assertEquals(2000.0, (float) $advance->fresh()->remaining);

        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();
        $item = $run->items()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(1000.0, (float) $item->other_deductions);
    }

    // كل موظف جديد ينشأ له حساب مستخدم مرتبط تلقائيا ويضاف للمنشأة
    public function test_employee_creation_auto_creates_linked_user(): void
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();

        $response = $this->actingAs($user)->post(route('facility.hr.employees.store'), [
            'translations' => [
                ['locale' => 'ar', 'name' => 'عامل اختبار', 'job_title' => 'نجار'],
            ],
            'id_type' => 'iqama',
            'contract_type' => 'limited',
            'basic_salary' => 3000,
            'status' => 'active',
            'phone' => '+966500000001',
        ]);

        $employee = Employee::where('facility_id', $facility->id)->latest('id')->first();
        $this->assertNotNull($employee);
        $this->assertNotNull($employee->user_id, 'employee must have a linked user account');

        $linked = \App\Models\User::find($employee->user_id);
        $this->assertSame('عامل اختبار', $linked->name);
        $this->assertSame('+966500000001', $linked->phone_number);
        $this->assertTrue($facility->users()->where('users.id', $linked->id)->exists(), 'user must be attached to the facility');
        // no facility role → default-deny, employee workspace only
        $this->assertEquals(0, \Illuminate\Support\Facades\DB::table('user_facility_role')->where('user_id', $linked->id)->count());
    }

    // الموظف المنتهي قبل الشهر لا يدخل المسير
    public function test_employee_terminated_before_period_is_excluded(): void
    {
        [$user, $facility] = $this->setupFacilityWithEmployee([
            'status' => 'terminated',
            'termination_date' => '2025-03-10',
        ]);

        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04']);
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();

        $this->assertEquals(0, $run->items()->count());
        $this->assertEquals(0.0, (float) $run->total_net);
    }
}
