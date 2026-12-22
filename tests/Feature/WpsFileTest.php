<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\FacilityWpsSetting;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Models\User;
use App\Support\FacilityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Wage-protection file of a payroll run: company settings, blocking checks, the file, isolation. */
class WpsFileTest extends TestCase
{
    use RefreshDatabase;

    private function company(): array
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $facility->update(['owner_user_id' => $user->id]);
        $e = Employee::create([
            'facility_id' => $facility->id, 'nationality' => 'IN', 'id_type' => 'iqama', 'id_number' => '2123456789',
            'basic_salary' => 4000, 'housing_allowance' => 1000, 'transport_allowance' => 400, 'other_allowance' => 100,
            'hire_date' => '2024-01-01', 'status' => 'active', 'iban' => 'SA0380000000608010167519',
        ]);
        $e->translations()->create(['locale' => 'ar', 'name' => 'محمد عامل']);
        $this->actingAs($user)->post(route('facility.hr.payroll.generate'), ['period' => '2025-04'])->assertSessionHasNoErrors();
        $run = PayrollRun::where('facility_id', $facility->id)->where('period', '2025-04')->firstOrFail();

        return [$user, $facility, $e, $run];
    }

    public function test_the_file_is_blocked_until_settings_and_approval_then_downloads(): void
    {
        [$user, $facility, $e, $run] = $this->company();

        $this->actingAs($user)->get(route('facility.hr.payroll.wps', $run))->assertOk()
            ->assertSee(__('رقم المنشأة في الموارد البشرية غير مسجل في إعدادات حماية الأجور'))
            ->assertSee(__('المسير لم يعتمد بعد'));
        $this->actingAs($user)->get(route('facility.hr.payroll.wps.download', $run))->assertRedirect(route('facility.hr.payroll.wps', $run));

        $this->actingAs($user)->post(route('facility.hr.payroll.wps-settings.update'), ['mol_establishment_number' => '1-123456', 'iban' => 'GB00'])->assertSessionHasErrors('iban');
        $this->actingAs($user)->post(route('facility.hr.payroll.wps-settings.update'), [
            'mol_establishment_number' => '1-123456', 'cr_number' => '1010123456', 'bank_name' => 'مصرف الراجحي', 'iban' => 'sa44 2000 0001 2345 6789 1234',
        ])->assertSessionHasNoErrors();
        $this->assertSame('SA4420000001234567891234', FacilityWpsSetting::for($facility->id)->iban);
        $run->update(['status' => 'approved']);

        $csv = $this->actingAs($user)->get(route('facility.hr.payroll.wps.download', $run))->assertOk()->getContent();
        $this->assertStringContainsString('"Establishment Number",1-123456', $csv);
        $this->assertStringContainsString('2123456789,"محمد عامل"', $csv);
        // Al Rajhi bank code 80, basic 4000, housing 1000, other 500, no deductions, net 5500
        $this->assertStringContainsString(',80,SA0380000000608010167519,4000.00,1000.00,500.00,0.00,5500.00,2025-04', $csv);
    }

    public function test_bad_employee_data_is_listed(): void
    {
        [$user, $facility, $e, $run] = $this->company();
        FacilityWpsSetting::create(['facility_id' => $facility->id, 'mol_establishment_number' => '1-1', 'iban' => 'SA4420000001234567891234']);
        $run->update(['status' => 'approved']);
        $e->update(['iban' => null, 'id_number' => '123']);

        $this->actingAs($user)->get(route('facility.hr.payroll.wps', $run))->assertOk()
            ->assertSee('محمد عامل: ' . __('الآيبان غير مسجل أو غير صحيح'), false)
            ->assertDontSee(route('facility.hr.payroll.wps.download', $run), false);
    }

    public function test_companies_are_isolated_and_settings_need_payroll_rights(): void
    {
        [$a, $facilityA, $e, $run] = $this->company();
        [$b] = $this->company();
        FacilityWpsSetting::create(['facility_id' => $facilityA->id, 'mol_establishment_number' => '1-777', 'iban' => 'SA4420000001234567891234']);

        $this->actingAs($b)->get(route('facility.hr.payroll.wps', $run))->assertNotFound();
        $this->actingAs($b)->get(route('facility.hr.payroll.wps.download', $run))->assertNotFound();
        $this->actingAs($b)->get(route('facility.hr.payroll.wps-settings'))->assertOk()->assertDontSee('1-777');

        FacilityAccess::ensureCatalog();
        $role = Role::create(['facility_id' => $facilityA->id, 'name' => 'viewer', 'is_active' => true, 'project_scope' => 'all']);
        $role->permissions()->sync(DB::table('permissions')->where('name', 'payroll.view')->pluck('id'));
        $viewer = $this->makeUser('member');
        $viewer->facilities()->attach($facilityA->id);
        DB::table('user_facility_role')->insert(['user_id' => $viewer->id, 'facility_id' => $facilityA->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        FacilityAccess::flush();
        $this->actingAs($viewer)->get(route('facility.hr.payroll.wps-settings'))->assertOk()->assertSee('1-777');
        $this->actingAs($viewer)->postJson(route('facility.hr.payroll.wps-settings.update'), ['mol_establishment_number' => '9-9', 'iban' => 'SA4420000001234567891234'])->assertForbidden();
        $this->assertSame('1-777', FacilityWpsSetting::for($facilityA->id)->mol_establishment_number);
    }
}
