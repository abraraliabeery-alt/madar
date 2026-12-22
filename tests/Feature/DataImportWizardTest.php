<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Support\DataImport\DataImporter;
use App\Support\DataImport\SheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Data migration wizard: template, mapping, validation report, all-or-nothing commit, batch rollback. */
class DataImportWizardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private $facility;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeFacilityUser();
        $this->facility = $this->owner->facilities()->first();
        $this->facility->update(['owner_user_id' => $this->owner->id]);
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->owner->id);
        }
        \App\Models\AccountingPeriod::create(['period_name' => 'FY2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'period_type' => 'yearly',
            'status' => 'open', 'is_current' => true, 'facility_id' => $this->facility->id, 'created_by' => $this->owner->id]);
        $this->actingAs($this->owner);
    }

    private function csv(array $rows, string $name = 'data.csv'): UploadedFile
    {
        $out = "\xEF\xBB\xBF";
        foreach ($rows as $r) {
            $out .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $r)) . "\r\n";
        }

        return UploadedFile::fake()->createWithContent($name, $out);
    }

    private function xlsx(array $rows, string $name = 'data.xlsx'): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        (new Xlsx($book))->save($tmp);

        return UploadedFile::fake()->createWithContent($name, file_get_contents($tmp));
    }

    private function upload(string $entity, UploadedFile $file): string
    {
        $res = $this->post(route('facility.data-import.store'), ['entity' => $entity, 'file' => $file]);
        $res->assertRedirect();
        $this->assertMatchesRegularExpression('#/data-import/([A-Za-z0-9]{24})$#', $res->headers->get('Location'), (string) session('error'));
        preg_match('#/data-import/([A-Za-z0-9]{24})$#', $res->headers->get('Location'), $m);

        return $m[1];
    }

    private function batchId(): int
    {
        return (int) DB::table('import_batches')->where('facility_id', $this->facility->id)->max('id');
    }

    public function test_templates_download_with_every_field(): void
    {
        foreach (DataImporter::entities() as $key => $entity) {
            $bytes = $this->get(route('facility.data-import.template', $key))->assertOk()->getContent();
            $tmp = tempnam(sys_get_temp_dir(), 't') . '.xlsx';
            file_put_contents($tmp, $bytes);
            [$headers] = SheetReader::read($tmp, 'x.xlsx');
            $this->assertCount(count($entity->fields()), $headers, $key);
            // the template's own headers map back to every field automatically
            $this->assertCount(count($entity->fields()), DataImporter::guessMapping($entity, $headers), $key);
        }
        $this->get(route('facility.data-import.template', 'nope'))->assertNotFound();
    }

    public function test_chart_of_accounts_children_before_parents_then_rollback(): void
    {
        $token = $this->upload('chart_of_accounts', $this->csv([
            ['رقم الحساب', 'اسم الحساب', 'النوع', 'الحساب الأب'],
            ['1151', 'الراجحي - جاري', 'أصول', '1150'],    // child first
            ['1150', 'البنوك', 'أصل', ''],
            ['5300', 'مصروفات المعدات', 'مصروفات', ''],
        ]));
        $this->get(route('facility.data-import.map', $token))->assertOk()->assertViewHas('problems', [])->assertSee('البنوك');
        $this->post(route('facility.data-import.commit', $token))->assertRedirect(route('facility.data-import.index'));

        $child = ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1151')->first();
        $this->assertSame('1150', $child->parentAccount->account_code);
        $this->assertSame(['asset', 'debit', 2], [$child->account_type, $child->normal_balance, (int) $child->level]);
        $this->assertSame('debit', ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '5300')->value('normal_balance'));

        $this->post(route('facility.data-import.rollback', $this->batchId()))->assertSessionHas('success');
        $this->assertSame(0, ChartOfAccount::where('facility_id', $this->facility->id)->whereIn('account_code', ['1150', '1151', '5300'])->count());
        $this->assertSame('rolled_back', DB::table('import_batches')->where('id', $this->batchId())->value('status'));
        $this->post(route('facility.data-import.rollback', $this->batchId()))->assertSessionHas('error');   // only once
    }

    public function test_validation_report_blocks_the_whole_file(): void
    {
        $before = ChartOfAccount::where('facility_id', $this->facility->id)->count();
        $token = $this->upload('chart_of_accounts', $this->csv([
            ['Account code', 'Account name', 'Type', 'Parent'],
            ['9100', 'سليم', 'revenue', ''],
            ['1100', 'موجود مسبقا', 'asset', ''],
            ['9200', 'نوع خاطئ', 'شيء', ''],
            ['9300', 'أب مفقود', 'expense', '7777'],
            ['9100', 'مكرر', 'revenue', ''],
        ]));
        $errors = $this->get(route('facility.data-import.map', $token))->assertOk()->viewData('problems');
        $this->assertSame([3, 4, 5, 6], array_keys($errors));
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('error');
        $this->assertSame($before, ChartOfAccount::where('facility_id', $this->facility->id)->count());
        $this->assertSame(0, DB::table('import_batches')->count());

        // a required field not mapped is reported once for the whole file
        $this->post(route('facility.data-import.check', $token), ['map' => [0 => 'code', 1 => 'name_ar']]);
        $errors = $this->get(route('facility.data-import.map', $token))->viewData('problems');
        $this->assertSame([0], array_keys($errors));
    }

    public function test_opening_balances_post_one_journal_and_rollback_reverses_it(): void
    {
        $token = $this->upload('opening_balances', $this->csv([
            ['الحساب', 'مدين', 'دائن'],
            ['1100', '250,000.50', ''],
            ['1300', '١٢٠٠٠٠', ''],          // Arabic-Indic digits
            ['2100', '', '90000'],
        ]));
        // unbalanced and no date: refused
        $errors = $this->get(route('facility.data-import.map', $token))->viewData('problems');
        $this->assertCount(2, $errors[0]);
        $this->post(route('facility.data-import.check', $token), ['map' => [0 => 'code', 1 => 'debit', 2 => 'credit'], 'options' => ['as_of' => '2026-01-01', 'balance_to_equity' => 1]]);
        $this->get(route('facility.data-import.map', $token))->assertViewHas('problems', []);
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');

        $journal = JournalEntry::where('facility_id', $this->facility->id)->latest('id')->first();
        $this->assertSame('2026-01-01', substr((string) $journal->entry_date, 0, 10));
        $this->assertSame('opening', $journal->source);
        $lines = DB::table('accounting_entries')->where('journal_entry_id', $journal->id)->get();
        $this->assertEqualsWithDelta(370000.50, $lines->where('entry_type', 'debit')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(370000.50, $lines->where('entry_type', 'credit')->sum('amount'), 0.001);   // difference 280,000.50 to opening equity

        $this->post(route('facility.data-import.rollback', $this->batchId()))->assertSessionHas('success');
        $this->assertNotNull($journal->fresh()->reversed_by_id);
    }

    public function test_customers_and_suppliers_from_excel_with_duplicate_checks(): void
    {
        Supplier::create(['facility_id' => $this->facility->id, 'name' => 'مورد قديم', 'is_active' => true]);
        $token = $this->upload('suppliers', $this->xlsx([
            ['اسم المورد', 'الرقم الضريبي', 'السجل التجاري', 'IBAN', 'مدة السداد'],
            ['مؤسسة الحديد', '310123456700003', '1010123456', 'SA03 8000 0000 6080 1016 7519', 30],
            ['مورد قديم', '', '', '', ''],
            ['خطأ ضريبي', '123', '', '', ''],
        ]));
        $this->assertSame([3, 4], array_keys($this->get(route('facility.data-import.map', $token))->viewData('problems')));

        $token = $this->upload('suppliers', $this->xlsx([
            ['اسم المورد', 'الرقم الضريبي', 'IBAN'],
            ['مؤسسة الحديد', '310123456700003', 'SA03 8000 0000 6080 1016 7519'],
        ]));
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');
        $this->assertSame('SA0380000000608010167519', Supplier::where('name', 'مؤسسة الحديد')->value('iban'));

        $token = $this->upload('customers', $this->csv([
            ['اسم العميل', 'الرقم الضريبي', 'الجوال', 'البريد'],
            ['شركة البناء المتحدة', '300000000000003', '0501234567', 'a@b.sa'],
            ['أفراد', '', '0550000000', ''],
        ]));
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');
        $t = DB::table('tenants as t')->join('tenant_translations as tr', 'tr.tenant_id', '=', 't.id')->where('t.facility_id', $this->facility->id)->where('tr.name', 'شركة البناء المتحدة')->first();
        $this->assertSame(['300000000000003', 1], [$t->vat_number, (int) $t->is_company]);
    }

    public function test_employees_with_excel_dates(): void
    {
        $token = $this->upload('employees', $this->xlsx([
            ['الاسم', 'الرقم الوظيفي', 'رقم الإقامة', 'نوع الهوية', 'تاريخ المباشرة', 'الراتب الأساسي', 'بدل السكن', 'الجنسية'],
            ['محمد', 'E-1', '2123456789', 'إقامة', 45352, 6000, 1500, 'eg'],    // 45352 = 2024-03-01 as an Excel serial
            ['سالم', 'E-2', '1123456789', 'هوية وطنية', '01/02/2025', 9000, '', 'SA'],
        ]));
        $this->get(route('facility.data-import.map', $token))->assertViewHas('problems', []);
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');
        $e = Employee::where('facility_id', $this->facility->id)->where('employee_number', 'E-1')->first();
        $this->assertSame(['2024-03-01', 'iqama', 'EG', 1500.0], [$e->hire_date->toDateString(), $e->id_type, $e->nationality, (float) $e->housing_allowance]);
        $this->assertSame('2025-02-01', Employee::where('employee_number', 'E-2')->first()->hire_date->toDateString());
        $this->assertNull($e->user_id);
    }

    public function test_open_invoices_carry_no_journal_and_projects_boq_group_by_name(): void
    {
        $journals = JournalEntry::where('facility_id', $this->facility->id)->count();
        $token = $this->upload('open_invoices', $this->csv([
            ['رقم الفاتورة', 'العميل', 'تاريخ الفاتورة', 'تاريخ الاستحقاق', 'الإجمالي', 'الضريبة', 'المدفوع'],
            ['OLD-1', 'شركة أ', '2025-11-01', '2025-12-01', '115000', '15000', '40000'],
            ['OLD-2', 'شركة ب', '2026-12-01', '2027-01-30', '23000', '3000', ''],
        ]));
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');
        $inv = Invoice::where('facility_id', $this->facility->id)->where('invoice_number', 'OLD-1')->first();
        $this->assertSame(['sale', 'overdue', 75000.0], [$inv->invoice_type, $inv->status, (float) $inv->remaining_amount]);
        $this->assertSame('sent', Invoice::where('invoice_number', 'OLD-2')->value('status'));
        $this->assertSame($journals, JournalEntry::where('facility_id', $this->facility->id)->count());
        $this->assertSame(0, DB::table('accounting_entries')->where('reference_type', 'invoice')->whereIn('reference_id', [$inv->id])->count());

        // same number again → refused
        $token = $this->upload('open_bills', $this->csv([['رقم الفاتورة', 'المورد', 'تاريخ الفاتورة', 'الإجمالي'], ['OLD-1', 'مورد', '2025-11-01', '100']]));
        $this->assertArrayHasKey(2, $this->get(route('facility.data-import.map', $token))->viewData('problems'));

        $cityId = DB::table('cities')->insertGetId(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $token = $this->upload('projects_boq', $this->csv([
            ['اسم المشروع', 'رمز البند', 'وصف البند', 'الوحدة', 'الكمية', 'سعر الوحدة'],
            ['فيلا الملقا', 'A-1', 'حفر', 'م3', '300', '25'],
            ['فيلا الملقا', 'A-2', 'خرسانة', 'م3', '120', '850'],
            ['برج العليا', 'B-1', 'خرسانة', 'م3', '900', '820'],
        ]));
        $this->assertSame([0], array_keys($this->get(route('facility.data-import.map', $token))->viewData('problems')));   // city needed
        $this->post(route('facility.data-import.check', $token), ['map' => [0 => 'project', 1 => 'code', 2 => 'description', 3 => 'unit', 4 => 'quantity', 5 => 'unit_rate'], 'options' => ['city_id' => $cityId]]);
        $this->post(route('facility.data-import.commit', $token))->assertSessionHas('success');
        $villa = DB::table('product_translations')->where('title', 'فيلا الملقا')->value('product_id');
        $this->assertSame(2, DB::table('boq_items')->where('product_id', $villa)->count());
        $batch = $this->batchId();

        // once the project has a schedule the batch can no longer be undone
        \App\Models\ProjectPhase::create(['facility_id' => $this->facility->id, 'product_id' => $villa, 'start_date' => '2026-01-01', 'end_date' => '2026-02-01']);
        $this->post(route('facility.data-import.rollback', $batch))->assertSessionHas('error');
        $this->assertSame(3, DB::table('boq_items')->where('facility_id', $this->facility->id)->count());
    }

    public function test_other_companies_and_members_without_permission_are_kept_out(): void
    {
        $token = $this->upload('suppliers', $this->csv([['الاسم'], ['مورد سري']]));
        $this->post(route('facility.data-import.commit', $token));
        $batch = $this->batchId();

        $intruder = $this->makeFacilityUser();
        $intruder->facilities()->first()->update(['owner_user_id' => $intruder->id]);
        $this->actingAs($intruder);
        $this->get(route('facility.data-import.index'))->assertOk()->assertDontSee('مورد سري');
        $token2 = $this->upload('suppliers', $this->csv([['الاسم'], ['x']]));
        $this->actingAs($this->owner)->get(route('facility.data-import.map', $token2))->assertNotFound();   // tokens are per company and user
        $this->actingAs($intruder)->post(route('facility.data-import.rollback', $batch))->assertSessionHas('error');
        $this->assertSame(1, Supplier::where('name', 'مورد سري')->count());

        // a team member whose role lacks settings.edit
        \App\Support\FacilityAccess::ensureCatalog();
        $role = \App\Models\Role::create(['facility_id' => $this->facility->id, 'name' => 'R' . uniqid(), 'is_active' => true]);
        $role->permissions()->sync(DB::table('permissions')->whereIn('name', ['projects.view'])->pluck('id'));
        $member = $this->makeUser('member');
        $member->facilities()->attach($this->facility->id);
        DB::table('user_facility_role')->insert(['user_id' => $member->id, 'facility_id' => $this->facility->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        \App\Support\FacilityAccess::flush();
        $this->assertContains($this->actingAs($member)->get(route('facility.data-import.index'))->status(), [302, 403]);
        $this->assertContains($this->actingAs($member)->post(route('facility.data-import.rollback', $batch))->status(), [302, 403]);
        $this->assertSame('committed', DB::table('import_batches')->where('id', $batch)->value('status'));
    }
}
