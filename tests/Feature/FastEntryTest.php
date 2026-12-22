<?php

namespace Tests\Feature;

use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\DailyReport;
use App\Models\Facility;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\User;
use App\Models\WorkspaceDocument;
use App\Services\BoqImportService;
use App\Services\ContractingService;
use App\Services\CostCenterService;
use App\Services\SiteOperationsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تسهيل الإدخال: استيراد جدول الكميات من Excel، نسخ التقرير اليومي وصور الكاميرا، المستخلص من التقارير، قوالب المشاريع، والبحث الشامل. */
class FastEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Facility $facility;
    private Product $project;
    private int $cityId;

    protected function setUp(): void
    {
        parent::setUp();
        $categoryId = DB::table('facility_categories')->insertGetId([
            'name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->user = $this->makeFacilityUser();
        $this->facility = $this->user->facilities()->firstOrFail();
        $this->facility->update(['facility_category_id' => $categoryId, 'owner_user_id' => $this->user->id]);
        $this->actingAs($this->user);
        (new \ReflectionProperty(\App\Support\ContractingLedger::class, 'isContractor'))->setValue(null, []);
        CostCenterService::flush();
        if (!ChartOfAccount::where('facility_id', $this->facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($this->facility->id, $this->user->id);
        }
        \App\Support\ContractingLedger::ensureAll($this->facility->id);

        $this->cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->project = $this->newProject('برج الماجدية');
    }

    private function newProject(string $title): Product
    {
        $p = new Product();
        $p->forceFill(['facility_id' => $this->facility->id, 'owner_user_id' => $this->user->id, 'city_id' => $this->cityId, 'is_active' => true])->save();
        DB::table('product_translations')->insert(['product_id' => $p->id, 'locale' => 'ar', 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    private function item(string $code, float $qty = 100): BoqItem
    {
        $i = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'code' => $code, 'unit' => 'm3', 'quantity' => $qty, 'unit_rate' => 1000, 'sort' => 1]);
        $i->translations()->create(['locale' => 'ar', 'description' => 'بند ' . $code]);

        return $i;
    }

    // ─────────────── BOQ from Excel ───────────────

    public function test_boq_csv_preview_reports_each_row_and_imports_only_after_confirmation(): void
    {
        $this->item('9.9');
        $csv = "\xEF\xBB\xBF" . "جدول كميات مشروع البرج\n"
            . "رقم البند,وصف البند,الوحدة,الكمية,سعر الوحدة\n"
            . ",أعمال الخرسانة,,,\n"                         // section heading: skipped
            . "1.1,خرسانة مسلحة للقواعد,م3,\"1,200\",950\n"      // thousands separator
            . "1.2,حديد تسليح,طن,٤٥,3200\n"                     // Arabic digits
            . "1.3,بلوك,كرتون,10,5\n"                           // unknown unit
            . "1.4,,م2,10,5\n"                                  // no description
            . "1.1,مكرر,م3,1,1\n"                               // duplicate code in the file
            . "9.9,موجود,م3,1,1\n"                              // code already in the BOQ
            . "1.5,لياسة,م2,-3,25\n";                           // negative quantity
        $file = UploadedFile::fake()->createWithContent('boq.csv', $csv);

        $res = $this->post(route('facility.projects.boq.import.preview', $this->project), ['file' => $file]);
        $res->assertRedirect();
        $url = $res->headers->get('Location');
        $this->assertStringContainsString('import=', $url);
        $this->assertSame(1, BoqItem::where('product_id', $this->project->id)->count(), 'nothing is saved at preview');

        $page = $this->get($url)->assertOk();
        $page->assertSee('وحدة غير معروفة')->assertSee('وصف البند مطلوب')->assertSee('مكرر في الملف')->assertSee('موجود مسبقا')->assertSee('لا تكون سالبة')->assertSee('عنوان قسم');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $preview = app(BoqImportService::class)->recall($this->user->id, $this->project, $q['import']);
        $this->assertSame(2, $preview['valid']);
        $this->assertSame(5, $preview['invalid']);
        $this->assertSame(1, $preview['skipped']);
        $first = collect($preview['rows'])->firstWhere('code', '1.1');
        $this->assertSame(1200.0, $first['quantity']);
        $this->assertSame('m3', $first['unit']);
        $this->assertSame(45.0, collect($preview['rows'])->firstWhere('code', '1.2')['quantity']);

        // With errors present, all-or-nothing unless the user ticks "valid rows only"
        $this->post(route('facility.projects.boq.import.confirm', $this->project), ['token' => $q['import']])->assertSessionHasErrors('file');
        $this->assertSame(1, BoqItem::where('product_id', $this->project->id)->count());
        $this->post(route('facility.projects.boq.import.confirm', $this->project), ['token' => $q['import'], 'only_valid' => 1])->assertSessionHas('success');
        $items = BoqItem::where('product_id', $this->project->id)->with('translations')->orderBy('sort')->get();
        $this->assertSame(['9.9', '1.1', '1.2'], $items->pluck('code')->all());
        $this->assertSame('ton', $items[2]->unit);
        $this->assertSame('خرسانة مسلحة للقواعد', $items[1]->tr('description'));

        // The preview is single use
        $this->post(route('facility.projects.boq.import.confirm', $this->project), ['token' => $q['import'], 'only_valid' => 1])->assertSessionHasErrors('file');
        $this->assertSame(3, BoqItem::where('product_id', $this->project->id)->count());
    }

    public function test_boq_from_an_xlsx_file_and_from_pasted_cells(): void
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray([
            ['Item', 'Description', 'Unit', 'Qty', 'Rate'],
            ['A1', 'Excavation', 'cum', 500, 18.5],
            ['A2', 'Backfill', 'm3', 300, 12],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'boq') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $res = $this->post(route('facility.projects.boq.import.preview', $this->project), ['file' => new UploadedFile($path, 'boq.xlsx', null, null, true)]);
        parse_str(parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->post(route('facility.projects.boq.import.confirm', $this->project), ['token' => $q['import']])->assertSessionHas('success');
        $this->assertEquals(9250, (float) BoqItem::where('product_id', $this->project->id)->where('code', 'A1')->value('quantity') * 18.5);
        @unlink($path);

        // Cells pasted from Excel without a header: code, description, unit, quantity, rate
        $res = $this->post(route('facility.projects.boq.import.preview', $this->project), ['paste' => "B1\tبلاط\tم2\t250\t85\nB2\tدهان\tم2\t400\t22"]);
        parse_str(parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->post(route('facility.projects.boq.import.confirm', $this->project), ['token' => $q['import']])->assertSessionHas('success');
        $this->assertSame(4, BoqItem::where('product_id', $this->project->id)->count());

        // Another company cannot use this project's import
        $other = $this->makeFacilityUser();
        $this->actingAs($other)->post(route('facility.projects.boq.import.preview', $this->project), ['paste' => "C1\tx\tm2\t1\t1"])->assertStatus(404);
    }

    // ─────────────── daily report: copy, camera, certificate ───────────────

    public function test_daily_report_copies_yesterday_takes_camera_photos_and_feeds_the_certificate(): void
    {
        Storage::fake('local');
        $concrete = $this->item('1');
        $steel = $this->item('2', 50);

        // Day 1: crews and quantities, approved
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => '2026-11-01'])->assertSessionHas('success');
        $d1 = DailyReport::where('product_id', $this->project->id)->firstOrFail();
        $this->put(route('facility.projects.site.daily.update', [$this->project, $d1]), [
            'weather' => 'hot', 'work_hours' => 9,
            'labour' => [['trade' => 'mason', 'workers' => 6, 'hours' => 9, 'daily_rate' => 150], ['trade' => 'labourer', 'workers' => 10, 'hours' => 9, 'daily_rate' => 90]],
            'progress' => [['boq_item_id' => $concrete->id, 'quantity' => 12.5], ['boq_item_id' => $steel->id, 'quantity' => 3]],
        ])->assertSessionHas('success');
        app(SiteOperationsService::class)->approveReport($d1->fresh());

        // Day 2 starts as a copy: same crews and items, no quantities
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => '2026-11-02', 'copy_previous' => 1])->assertSessionHas('success');
        $d2 = DailyReport::where('product_id', $this->project->id)->whereDate('report_date', '2026-11-02')->with(['labour', 'progress'])->firstOrFail();
        $this->assertSame('draft', $d2->status);
        $this->assertSame(9.0, (float) $d2->work_hours);
        $this->assertSame([6, 10], $d2->labour->pluck('workers')->map(fn ($w) => (int) $w)->all());
        $this->assertEqualsCanonicalizing([$concrete->id, $steel->id], $d2->progress->pluck('boq_item_id')->all());
        $this->assertSame(0.0, (float) $d2->progress->sum('quantity'));
        // without the option the day starts empty
        $this->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => '2026-11-03'])->assertSessionHas('success');
        $this->assertSame(0, DailyReport::whereDate('report_date', '2026-11-03')->where('product_id', $this->project->id)->firstOrFail()->labour()->count());

        // Day 2 quantities, photos from the phone camera, approved
        $this->put(route('facility.projects.site.daily.update', [$this->project, $d2]), [
            'labour' => [['trade' => 'mason', 'workers' => 6, 'hours' => 9, 'daily_rate' => 150]],
            'progress' => [['boq_item_id' => $concrete->id, 'quantity' => 7.5]],
        ])->assertSessionHas('success');
        $this->post(route('facility.projects.site.daily.photos', [$this->project, $d2]), ['photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertSessionHas('success');
        $this->post(route('facility.projects.site.daily.photos', [$this->project, $d2]), ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertSessionHasErrors();
        $photos = WorkspaceDocument::where('attachable_type', 'daily_report')->where('attachable_id', $d2->id)->with('revisions')->get();
        $this->assertCount(2, $photos);
        $page = $this->get(route('facility.projects.site', [$this->project, 'tab' => 'daily', 'report' => $d2->id]))->assertOk();
        $page->assertSee('capture="environment"', false)->assertSee('data-grid="labour"', false)->assertSee('data-autosave="daily-' . $d2->id . '"', false);
        $this->get(route('facility.projects.site.daily.photo', [$this->project, $photos[0]->revisions->first()]))->assertOk();
        app(SiteOperationsService::class)->approveReport($d2->fresh());

        // A draft report does not count; approved ones add up per BOQ line
        $this->put(route('facility.projects.site.daily.update', [$this->project, DailyReport::whereDate('report_date', '2026-11-03')->first()]), [
            'progress' => [['boq_item_id' => $concrete->id, 'quantity' => 100]],
        ]);
        $qty = app(ContractingService::class)->dailyExecutedQty($this->project);
        $this->assertSame(20.0, $qty[$concrete->id]);
        $this->assertSame(3.0, $qty[$steel->id]);
        $this->assertSame(12.5, app(ContractingService::class)->dailyExecutedQty($this->project, '2026-11-01')[$concrete->id]);

        // The certificate form offers to fill them in; the certificate itself goes through the normal checks
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'certificates']))->assertOk()
            ->assertSee('تعبئة الكميات من التقارير اليومية المعتمدة')->assertSee('data-daily="20"', false);
        $this->post(route('facility.projects.certificates.store', $this->project), ['retention_rate' => 10, 'qty' => [$concrete->id => 20, $steel->id => 3]])->assertSessionHas('success');
        $cert = \App\Models\PaymentCertificate::where('product_id', $this->project->id)->firstOrFail();
        $this->assertEquals(23000, (float) $cert->gross_this);
    }

    // ─────────────── project templates ───────────────

    public function test_new_project_from_an_earlier_one_copies_boq_programme_and_attributes_only(): void
    {
        $this->item('1', 80);
        $vo = BoqItem::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'variation_order_id' => 999, 'code' => 'VO', 'unit' => 'm3', 'quantity' => 5, 'unit_rate' => 10, 'sort' => 2]);
        $phase = ProjectPhase::create(['facility_id' => $this->facility->id, 'product_id' => $this->project->id, 'start_date' => '2026-01-01', 'end_date' => '2026-02-15', 'progress' => 70, 'weight' => 40, 'sort' => 1]);
        $phase->translations()->create(['locale' => 'ar', 'name' => 'الهيكل الخرساني']);
        $attr = \App\Models\Attribute::create(['type' => 'text', 'key' => 'plot', 'facility_id' => $this->facility->id, 'entity_type' => 'product', 'is_active' => true]);
        $this->project->attributes()->attach($attr->id, ['value' => 'قطعة 55']);
        $categoryId = DB::table('categories')->insertGetId(['is_active' => true, 'platform_mode' => 'contracting', 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('facility.projects.create'))->assertOk()->assertSee('ابدأ من مشروع سابق');
        $this->post(route('facility.projects.store'), [
            'translations' => [['locale' => 'ar', 'title' => 'برج الماجدية 2']], 'category_id' => $categoryId, 'city_id' => $this->cityId,
            'template_id' => $this->project->id, 'template_quantities' => 1, 'start_date' => '2027-03-01',
        ])->assertRedirect()->assertSessionHas('success');
        $new = Product::whereHas('translations', fn ($q) => $q->where('title', 'برج الماجدية 2'))->firstOrFail();

        $boq = BoqItem::where('product_id', $new->id)->with('translations')->get();
        $this->assertCount(1, $boq);                                 // change-order lines are not copied
        $this->assertEquals(80, (float) $boq[0]->quantity);
        $this->assertSame('بند 1', $boq[0]->tr('description'));
        $ph = ProjectPhase::where('product_id', $new->id)->with('translations')->firstOrFail();
        $this->assertSame('2027-03-01', $ph->start_date->toDateString());
        $this->assertSame('2027-04-15', $ph->end_date->toDateString());
        $this->assertSame(0, (int) $ph->progress);
        $this->assertSame('الهيكل الخرساني', $ph->translations->first()->name);
        $this->assertSame('قطعة 55', $new->getAttributeValueByKey('plot'));
        $this->assertSame(0, \App\Models\PaymentCertificate::where('product_id', $new->id)->count());

        // Another company's project cannot be used as a template
        $other = $this->makeFacilityUser();
        $otherProject = new Product();
        $otherProject->forceFill(['facility_id' => $other->facilities()->first()->id, 'owner_user_id' => $other->id, 'city_id' => $this->cityId, 'is_active' => true])->save();
        $this->post(route('facility.projects.store'), ['title' => 'x', 'category_id' => $categoryId, 'city_id' => $this->cityId, 'template_id' => $otherProject->id])
            ->assertSessionHasErrors('template_id');
    }

    // ─────────────── search, palette and keyboard entry ───────────────

    public function test_global_search_finds_records_by_number_name_or_attribute_value(): void
    {
        $attr = \App\Models\Attribute::create(['type' => 'text', 'key' => 'permit', 'facility_id' => $this->facility->id, 'entity_type' => 'product', 'is_active' => true]);
        $this->project->attributes()->attach($attr->id, ['value' => 'BLD-7781']);
        $journal = \App\Services\JournalService::postLines($this->facility->id, '2026-11-01', 'قيد تسوية مصاريف الموقع', [
            ['account_code' => '1200', 'debit' => 100], ['account_code' => '3100', 'credit' => 100],
        ]);

        $r = $this->getJson(route('facility.search', ['q' => 'BLD-7781']))->assertOk()->json('results');
        $this->assertSame(route('facility.projects.show', $this->project), $r[0]['url']);
        $r = $this->getJson(route('facility.search', ['q' => 'الماجدية']))->json('results');
        $this->assertContains(route('facility.projects.show', $this->project), array_column($r, 'url'));
        $r = $this->getJson(route('facility.search', ['q' => 'تسوية مصاريف']))->json('results');
        $this->assertContains(route('facility.accounting.journals.show', $journal->id), array_column($r, 'url'));
        $this->assertSame([], $this->getJson(route('facility.search', ['q' => 'x']))->json('results'));

        // Nothing of another company
        $other = $this->makeFacilityUser();
        $this->assertSame([], $this->actingAs($other)->getJson(route('facility.search', ['q' => 'BLD-7781']))->json('results'));
    }

    public function test_entry_screens_carry_the_keyboard_grid_autosave_and_palette(): void
    {
        $page = $this->get(route('facility.accounting.journals.create'))->assertOk();
        $page->assertSee('data-grid="lines"', false)->assertSee('data-autosave="journal-new"', false)->assertSee('js/facility/fast-entry.js', false)->assertSee('data-url=', false);
        $this->get(route('facility.projects.commercial', [$this->project, 'tab' => 'boq']))->assertOk()
            ->assertSee('استيراد جدول الكميات من Excel')->assertSee('data-remember="boq-unit"', false);
        $this->assertFileExists(public_path('js/facility/fast-entry.js'));
    }
}
