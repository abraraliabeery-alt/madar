<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\BoqItem;
use App\Models\ChartOfAccount;
use App\Models\DailyReport;
use App\Models\Facility;
use App\Models\JournalEntry;
use App\Models\PaymentCertificate;
use App\Models\Product;
use App\Models\ProjectMember;
use App\Models\ProjectPhase;
use App\Models\SafetyIncident;
use App\Models\Subcontract;
use App\Models\User;
use App\Models\VariationOrder;
use App\Models\WorkspaceActivity;
use App\Models\WorkspaceDocument;
use App\Models\WorkspaceDocumentRevision;
use App\Models\WorkspaceRfi;
use App\Services\ProjectWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** مساحة المشروع المشتركة: الدعوات والنطاق، القبول داخل المنصة، المستخلص بقيد واحد لكل طرف، الاستيضاحات والمراسلات والمستندات والجدول والتقارير، والعزل التام. */
class ProjectWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $hostUser;
    private Facility $host;
    private User $aUser;
    private Facility $subA;
    private User $bUser;
    private Facility $subB;
    private Product $project;
    private BoqItem $item;
    private BoqItem $otherItem;
    private Subcontract $sub;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $category = DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        (new \ReflectionProperty(\App\Support\ContractingLedger::class, 'isContractor'))->setValue(null, []);
        \App\Services\CostCenterService::flush();
        foreach (['host' => 'المقاول الرئيسي', 'subA' => 'مؤسسة الباطن أ', 'subB' => 'مؤسسة الباطن ب'] as $key => $name) {
            $user = $this->makeFacilityUser();
            $facility = $user->facilities()->firstOrFail();
            $facility->update(['facility_category_id' => $category, 'owner_user_id' => $user->id, 'name' => $name]);
            if (!ChartOfAccount::where('facility_id', $facility->id)->where('account_code', '1100')->exists()) {
                ChartOfAccount::createDefaultAccounts($facility->id, $user->id);
            }
            // the facility became a contractor after it was created: forget the cached answer
            (new \ReflectionProperty(\App\Support\ContractingLedger::class, 'isContractor'))->setValue(null, []);
            \App\Support\ContractingLedger::ensureAll($facility->id);
            $this->{$key} = $facility->fresh();
            $this->{$key === 'host' ? 'hostUser' : ($key === 'subA' ? 'aUser' : 'bUser')} = $user;
        }
        $this->actingAs($this->hostUser);

        $cityId = DB::table('cities')->insertGetId(['name' => 'Riyadh', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = new Product();
        $p->forceFill(['facility_id' => $this->host->id, 'owner_user_id' => $this->hostUser->id, 'city_id' => $cityId, 'is_active' => true])->save();
        DB::table('product_translations')->insert(['product_id' => $p->id, 'locale' => 'ar', 'title' => 'برج الماجدية', 'created_at' => now(), 'updated_at' => now()]);
        $this->project = $p;
        $this->item = BoqItem::create(['facility_id' => $this->host->id, 'product_id' => $p->id, 'code' => '3.1', 'unit' => 'm3', 'quantity' => 500, 'unit_rate' => 1234.56, 'sort' => 1]);
        $this->item->translations()->create(['locale' => 'ar', 'description' => 'خرسانة مسلحة']);
        $this->otherItem = BoqItem::create(['facility_id' => $this->host->id, 'product_id' => $p->id, 'code' => '4.1', 'unit' => 'm2', 'quantity' => 100, 'unit_rate' => 987.65, 'sort' => 2]);
        $this->otherItem->translations()->create(['locale' => 'ar', 'description' => 'لياسة']);
        $this->sub = Subcontract::create(['facility_id' => $this->host->id, 'product_id' => $p->id, 'boq_item_id' => $this->item->id, 'value' => 100000, 'retention_rate' => 10]);
        $this->sub->translations()->create(['locale' => 'ar', 'subcontractor_name' => 'مؤسسة الباطن أ', 'scope' => 'أعمال الخرسانة']);
    }

    private function balance(string $code, int $facilityId): float
    {
        $a = ChartOfAccount::where('facility_id', $facilityId)->where('account_code', $code)->first();
        if (!$a) {
            return 0.0;
        }
        $net = (float) AccountingEntry::where('account_id', $a->id)->selectRaw("COALESCE(SUM(CASE WHEN entry_type='debit' THEN amount ELSE -amount END),0) n")->value('n');

        return round($a->normal_balance === 'credit' ? -$net : $net, 2);
    }

    /** Invite a company and accept as it. */
    private function join(Facility $f, User $u, array $extra = []): ProjectMember
    {
        $this->actingAs($this->hostUser)->post(route('facility.workspace.invite', $this->project), ['member' => (string) $f->id, 'role' => 'subcontractor'] + $extra)->assertSessionHas('success');
        $m = ProjectMember::where('product_id', $this->project->id)->where('member_facility_id', $f->id)->firstOrFail();
        $this->actingAs($u)->post(route('facility.workspace.members.respond', $m), ['decision' => 'accept'])->assertRedirect();

        return $m->fresh();
    }

    public function test_invitation_scope_and_strict_isolation(): void
    {
        // Not a member: nothing is reachable
        $this->actingAs($this->aUser)->get(route('facility.workspace.show', $this->project))->assertNotFound();

        // Invitation shows to the invited company, which accepts
        $this->actingAs($this->hostUser)->post(route('facility.workspace.invite', $this->project), ['member' => 'مؤسسة الباطن أ', 'role' => 'subcontractor', 'subcontract_id' => $this->sub->id,
            'modules' => ['rfis', 'correspondence', 'schedule', 'daily', 'safety', 'certificates']])->assertSessionHas('success');
        $this->actingAs($this->aUser)->get(route('facility.workspace.index'))->assertOk()->assertSee('برج الماجدية')->assertSee('قبول الانضمام');
        $m = ProjectMember::where('member_facility_id', $this->subA->id)->firstOrFail();
        $this->actingAs($this->aUser)->post(route('facility.workspace.members.respond', $m), ['decision' => 'accept']);
        $this->assertSame('active', $m->fresh()->status);
        $this->assertSame('pending', $this->sub->fresh()->acceptance_status);
        $this->assertSame($this->subA->id, (int) $this->sub->fresh()->subcontractor_facility_id);

        // A member cannot invite, and documents are outside A's scope
        $this->actingAs($this->aUser)->post(route('facility.workspace.invite', $this->project), ['member' => (string) $this->subB->id, 'role' => 'subcontractor'])->assertForbidden();
        $this->actingAs($this->aUser)->post(route('facility.workspace.documents.store', $this->project), ['title' => 'x', 'file' => UploadedFile::fake()->create('a.pdf', 10)])->assertForbidden();

        $this->join($this->subB, $this->bUser);

        // RFIs: host → A is invisible to B; members cannot address each other
        $this->actingAs($this->hostUser)->post(route('facility.workspace.rfis.store', $this->project), ['to_facility_id' => $this->subA->id, 'subject' => 'منسوب التسليح السري', 'question' => 'ما المنسوب؟'])->assertSessionHas('success');
        $this->actingAs($this->aUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'rfis']))->assertOk()->assertSee('منسوب التسليح السري');
        $this->actingAs($this->bUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'rfis']))->assertOk()->assertDontSee('منسوب التسليح السري');
        $this->actingAs($this->aUser)->post(route('facility.workspace.rfis.store', $this->project), ['to_facility_id' => $this->subB->id, 'subject' => 's', 'question' => 'q'])->assertSessionHas('error');
        $rfi = WorkspaceRfi::firstOrFail();
        $this->actingAs($this->bUser)->post(route('facility.workspace.rfis.answer', $rfi), ['answer' => 'تدخل'])->assertNotFound();

        // Prices and books: no member page shows the host's BOQ rates; members never see the host's ledger
        AccountingEntry::createDoubleEntry(ChartOfAccount::where('facility_id', $this->host->id)->where('account_code', '1200')->value('id'), ChartOfAccount::where('facility_id', $this->host->id)->where('account_code', '3100')->value('id'),
            777777, 'قيد سري للمقاول الرئيسي', $this->host->id, null, 'manual', null, null, null, $this->hostUser->id, now()->toDateString());
        foreach (['overview', 'commercial', 'rfis', 'letters', 'schedule', 'site', 'activity'] as $tab) {
            $this->actingAs($this->aUser)->get(route('facility.workspace.show', [$this->project, 'tab' => $tab]))->assertOk()
                ->assertDontSee('1,234.56')->assertDontSee('1234.56')->assertDontSee('987.65')->assertDontSee('777,777');
        }
        $this->actingAs($this->aUser)->get(route('facility.accounting.journals.index'))->assertOk()->assertDontSee('قيد سري للمقاول الرئيسي');
        // B sees nothing of A's subcontract
        $this->actingAs($this->bUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'commercial']))->assertOk()->assertDontSee('100,000.00')->assertDontSee('أعمال الخرسانة');
        // and cannot act on it
        $this->actingAs($this->bUser)->post(route('facility.workspace.subcontracts.respond', $this->sub), ['decision' => 'accept'])->assertNotFound();
        $this->assertSame('pending', $this->sub->fresh()->acceptance_status);

        // A removed company loses access
        $this->actingAs($this->hostUser)->delete(route('facility.workspace.members.remove', $m))->assertSessionHas('success');
        $this->actingAs($this->aUser)->get(route('facility.workspace.show', $this->project))->assertNotFound();
    }

    public function test_subcontract_variation_and_certificate_post_one_linked_journal_per_side(): void
    {
        $this->join($this->subA, $this->aUser, ['subcontract_id' => $this->sub->id]);

        // No certificate before the subcontract is accepted inside the platform
        $this->actingAs($this->aUser)->post(route('facility.workspace.certificates.submit', $this->sub), ['cumulative_percent' => 10])->assertSessionHas('error');
        $this->actingAs($this->aUser)->post(route('facility.workspace.subcontracts.respond', $this->sub), ['decision' => 'accept', 'note' => 'موافقون'])->assertSessionHas('success');
        $this->assertSame('accepted', $this->sub->fresh()->acceptance_status);

        // Variation issued by the main contractor, accepted by the subcontractor → subcontract value 120,000
        $this->actingAs($this->hostUser)->post(route('facility.workspace.variations.store', $this->sub), ['amount' => 20000, 'days' => 10, 'description' => 'زيادة كميات'])->assertSessionHas('success');
        $vo = VariationOrder::where('subcontract_id', $this->sub->id)->firstOrFail();
        $this->actingAs($this->aUser)->post(route('facility.workspace.variations.respond', $vo), ['decision' => 'accept'])->assertSessionHas('success');
        $this->assertEquals(120000, (float) $this->sub->fresh()->value);
        $this->assertSame('approved', $vo->fresh()->status);

        // Submit 50% with a document; returned; resubmitted
        $this->actingAs($this->aUser)->post(route('facility.workspace.certificates.submit', $this->sub), ['cumulative_percent' => 50, 'files' => [UploadedFile::fake()->create('measure.pdf', 50, 'application/pdf')]])->assertSessionHas('success');
        $cert = PaymentCertificate::where('subcontract_id', $this->sub->id)->firstOrFail();
        $this->assertSame('submitted', $cert->review_status);
        $this->assertSame(1, WorkspaceDocument::where('attachable_type', 'certificate')->where('attachable_id', $cert->id)->where('visibility', 'host')->count());
        $this->actingAs($this->hostUser)->post(route('facility.workspace.certificates.review', $cert), ['decision' => 'return'])->assertSessionHasErrors('note');
        $this->actingAs($this->hostUser)->post(route('facility.workspace.certificates.review', $cert), ['decision' => 'return', 'note' => 'أرفق محضر القياس'])->assertSessionHas('success');
        $this->assertSame('returned', $cert->fresh()->review_status);
        $this->actingAs($this->aUser)->post(route('facility.workspace.certificates.submit', $this->sub), ['cumulative_percent' => 50, 'files' => [UploadedFile::fake()->create('measure2.pdf', 50, 'application/pdf')]])->assertSessionHas('success');
        $this->assertNull(PaymentCertificate::find($cert->id));
        $cert = PaymentCertificate::where('subcontract_id', $this->sub->id)->firstOrFail();
        $this->assertEquals(60000, (float) $cert->gross_this);
        $this->assertEquals(6000, (float) $cert->retention_amount);
        $this->assertEquals(54000, (float) $cert->net_amount);

        // Approve: one journal in each company's books, balanced and linked
        $this->actingAs($this->hostUser)->post(route('facility.workspace.certificates.review', $cert), ['decision' => 'approve'])->assertSessionHas('success');
        $cert->refresh();
        $this->assertSame('approved', $cert->status);
        $hostJ = JournalEntry::findOrFail($cert->journal_entry_id);
        $subJ = JournalEntry::findOrFail($cert->counterpart_journal_id);
        $this->assertSame($this->host->id, (int) $hostJ->facility_id);
        $this->assertSame($this->subA->id, (int) $subJ->facility_id);
        $this->assertTrue($hostJ->isBalanced());
        $this->assertTrue($subJ->isBalanced());
        $this->assertSame($subJ->id, (int) $hostJ->counterpart_journal_id);
        $this->assertSame($hostJ->id, (int) $subJ->counterpart_journal_id);

        // Main contractor: cost 60,000, input VAT 8,100, payable 62,100, retention payable 6,000
        $this->assertEquals(60000, $this->balance('5400', $this->host->id));
        $this->assertEquals(8100, $this->balance('1140', $this->host->id));
        $this->assertEquals(62100, $this->balance('2100', $this->host->id));
        $this->assertEquals(6000, $this->balance('2120', $this->host->id));
        // Subcontractor: receivable 62,100, retention receivable 6,000, revenue 60,000, output VAT 8,100
        $this->assertEquals(62100, $this->balance('1300', $this->subA->id));
        $this->assertEquals(6000, $this->balance('1310', $this->subA->id));
        $this->assertEquals(60000, $this->balance('4300', $this->subA->id));
        $this->assertEquals(8100, $this->balance('2110', $this->subA->id));
        $this->assertSame(1, JournalEntry::where('facility_id', $this->subA->id)->count());

        // No double posting: a second approval is refused and nothing new is posted
        $before = AccountingEntry::count();
        $this->actingAs($this->hostUser)->post(route('facility.workspace.certificates.review', $cert), ['decision' => 'approve'])->assertSessionHas('error');
        $this->assertSame($before, AccountingEntry::count());

        // The subcontractor cannot approve its own certificate
        $this->actingAs($this->aUser)->post(route('facility.workspace.certificates.review', $cert), ['decision' => 'approve'])->assertForbidden();

        // A later certificate must exceed the approved cumulative percent
        $this->actingAs($this->aUser)->post(route('facility.workspace.certificates.submit', $this->sub), ['cumulative_percent' => 40])->assertSessionHas('error');
    }

    public function test_rfis_letters_documents_schedule_and_site_reports(): void
    {
        $this->join($this->subA, $this->aUser, ['subcontract_id' => $this->sub->id]);
        $this->join($this->subB, $this->bUser);
        $svc = app(ProjectWorkspaceService::class);

        // RFIs numbered per project; only the addressee answers, only the sender closes
        $this->actingAs($this->aUser)->post(route('facility.workspace.rfis.store', $this->project), ['to_facility_id' => $this->host->id, 'subject' => 'سماكة البلاطة', 'question' => '؟', 'due_date' => today()->toDateString()])->assertSessionHas('success');
        $this->actingAs($this->aUser)->post(route('facility.workspace.rfis.store', $this->project), ['to_facility_id' => $this->host->id, 'subject' => 'حديد الأعمدة', 'question' => '؟'])->assertSessionHas('success');
        $rfis = WorkspaceRfi::orderBy('seq')->get();
        $this->assertSame(['RFI-' . $this->project->id . '-001', 'RFI-' . $this->project->id . '-002'], $rfis->pluck('number')->all());
        $this->actingAs($this->aUser)->post(route('facility.workspace.rfis.answer', $rfis[0]), ['answer' => 'x'])->assertNotFound();
        $this->actingAs($this->hostUser)->post(route('facility.workspace.rfis.answer', $rfis[0]), ['answer' => '25 سم'])->assertSessionHas('success');
        $this->actingAs($this->aUser)->post(route('facility.workspace.rfis.close', $rfis[0]))->assertSessionHas('success');
        $this->assertSame('closed', $rfis[0]->fresh()->status);

        // Correspondence: site instructions only from the main contractor; acknowledged by the addressee
        $this->actingAs($this->aUser)->post(route('facility.workspace.letters.store', $this->project), ['to_facility_id' => $this->host->id, 'type' => 'instruction', 'subject' => 'x'])->assertSessionHas('error');
        $this->actingAs($this->hostUser)->post(route('facility.workspace.letters.store', $this->project), ['to_facility_id' => $this->subA->id, 'type' => 'instruction', 'subject' => 'إيقاف صب الدور الثالث'])->assertSessionHas('success');
        $letter = \App\Models\WorkspaceCorrespondence::firstOrFail();
        $this->assertSame('SI-' . $this->project->id . '-001', $letter->number);
        $this->actingAs($this->bUser)->post(route('facility.workspace.letters.acknowledge', $letter))->assertNotFound();
        $this->actingAs($this->aUser)->post(route('facility.workspace.letters.acknowledge', $letter))->assertSessionHas('success');
        $this->assertSame('acknowledged', $letter->fresh()->status);

        // Documents with revisions; private ones stay between the owner and the main contractor
        $this->actingAs($this->aUser)->post(route('facility.workspace.documents.store', $this->project), ['title' => 'مخطط تنفيذي للخرسانة', 'code' => 'SD-01', 'file' => UploadedFile::fake()->create('sd01.pdf', 100)])->assertSessionHas('success');
        $this->actingAs($this->aUser)->post(route('facility.workspace.documents.store', $this->project), ['title' => 'عرض سعر مورد خاص', 'visibility' => 'host', 'file' => UploadedFile::fake()->create('price.pdf', 10)])->assertSessionHas('success');
        $doc = WorkspaceDocument::where('code', 'SD-01')->firstOrFail();
        $private = WorkspaceDocument::where('visibility', 'host')->firstOrFail();
        $this->actingAs($this->hostUser)->post(route('facility.workspace.documents.revise', $doc), ['file' => UploadedFile::fake()->create('sd01-b.pdf', 100), 'note' => 'تعديل التسليح'])->assertSessionHas('success');
        $revs = WorkspaceDocumentRevision::where('workspace_document_id', $doc->id)->orderBy('revision')->get();
        $this->assertSame(['superseded', 'for_review'], $revs->pluck('status')->all());
        $this->assertSame(2, $doc->fresh()->current_revision);
        $this->actingAs($this->hostUser)->post(route('facility.workspace.revisions.review', $revs[1]), ['decision' => 'approve'])->assertSessionHas('success');
        $this->actingAs($this->aUser)->post(route('facility.workspace.revisions.review', $revs[1]), ['decision' => 'reject'])->assertForbidden();
        $this->actingAs($this->bUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'documents']))->assertOk()->assertSee('مخطط تنفيذي للخرسانة')->assertDontSee('عرض سعر مورد خاص');
        $this->actingAs($this->bUser)->get(route('facility.workspace.revisions.download', $private->latest))->assertNotFound();
        $this->actingAs($this->hostUser)->get(route('facility.workspace.revisions.download', $private->latest))->assertOk();
        $this->actingAs($this->bUser)->post(route('facility.workspace.documents.revise', $doc), ['file' => UploadedFile::fake()->create('hack.pdf', 1)])->assertNotFound();

        // Schedule: each subcontractor sees only its phases; the main contractor sees all with the critical path
        $phase = function (string $name, string $from, string $to) {
            $p = ProjectPhase::create(['facility_id' => $this->host->id, 'product_id' => $this->project->id, 'start_date' => $from, 'end_date' => $to, 'progress' => 0, 'weight' => 1, 'sort' => 1]);
            $p->translations()->create(['locale' => 'ar', 'name' => $name]);

            return $p;
        };
        $p1 = $phase('الهيكل الخرساني', today()->subDays(10)->toDateString(), today()->addDays(20)->toDateString());
        $p2 = $phase('اللياسة والتشطيب', today()->addDays(21)->toDateString(), today()->addDays(60)->toDateString());
        \App\Models\PhaseDependency::create(['phase_id' => $p2->id, 'predecessor_id' => $p1->id, 'type' => 'FS', 'lag_days' => 0]);
        $this->actingAs($this->hostUser)->post(route('facility.workspace.phases.assign', $p1), ['facility_id' => $this->subA->id])->assertSessionHas('success');
        $this->actingAs($this->hostUser)->post(route('facility.workspace.phases.assign', $p2), ['facility_id' => $this->subB->id])->assertSessionHas('success');
        $this->actingAs($this->aUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'schedule']))->assertOk()->assertSee('الهيكل الخرساني')->assertDontSee('اللياسة والتشطيب');
        $this->actingAs($this->hostUser)->get(route('facility.workspace.show', [$this->project, 'tab' => 'schedule']))->assertOk()->assertSee('اللياسة والتشطيب')->assertSee('مسار حرج');
        $this->actingAs($this->aUser)->post(route('facility.workspace.phases.progress', $p1), ['progress' => 40])->assertSessionHas('success');
        $this->assertEquals(40, (int) $p1->fresh()->progress);
        $this->actingAs($this->aUser)->post(route('facility.workspace.phases.progress', $p2), ['progress' => 90])->assertNotFound();

        // Daily report from the subcontractor: quantities on its own line, manpower without rates
        $this->actingAs($this->aUser)->post(route('facility.workspace.daily.store', $this->project), ['report_date' => today()->toDateString(), 'weather' => 'hot',
            'labour' => [['trade' => 'steel_fixer', 'workers' => 12]], 'progress' => [['boq_item_id' => $this->item->id, 'quantity' => 35]]])->assertSessionHas('success');
        $report = DailyReport::where('submitted_by_facility_id', $this->subA->id)->firstOrFail();
        $this->assertSame($this->host->id, (int) $report->facility_id);
        $this->assertSame('submitted', $report->status);
        $this->assertEquals(0, (float) $report->labour()->sum('cost'));
        $this->assertEquals(35, (float) $report->progress()->sum('quantity'));
        $this->actingAs($this->aUser)->post(route('facility.workspace.daily.store', $this->project), ['report_date' => today()->toDateString()])->assertSessionHas('error');
        $this->actingAs($this->aUser)->post(route('facility.workspace.daily.store', $this->project), ['report_date' => today()->subDay()->toDateString(),
            'progress' => [['boq_item_id' => $this->otherItem->id, 'quantity' => 5]]])->assertSessionHas('error');
        // the main contractor still writes its own report for the same day
        $this->actingAs($this->hostUser)->post(route('facility.projects.site.daily.store', $this->project), ['report_date' => today()->toDateString()]);
        $this->assertSame(1, DailyReport::where('product_id', $this->project->id)->where('submitted_by_facility_id', 0)->count());

        // Safety
        $this->actingAs($this->aUser)->post(route('facility.workspace.safety.store', $this->project), ['occurred_at' => now()->subHour()->format('Y-m-d H:i:s'), 'type' => 'near_miss', 'severity' => 'medium', 'title' => 'سقوط أداة من السقالة'])->assertSessionHas('success');
        $this->assertSame($this->subA->id, (int) SafetyIncident::firstOrFail()->submitted_by_facility_id);

        // Main contractor dashboard
        $d = $svc->dashboard($this->project);
        $rowA = $d['rows']->first(fn ($r) => (int) $r['member']->member_facility_id === $this->subA->id);
        $this->assertTrue($rowA['reported_today']);
        $this->assertSame(1, $rowA['open_incidents']);
        $this->assertEquals(40, $rowA['actual']);
        $this->assertSame(1, $d['reports_to_approve']);
        $this->assertSame(1, $d['documents_for_review']);   // the private quote from A is still waiting
        $this->actingAs($this->hostUser)->get(route('facility.workspace.show', $this->project))->assertOk()->assertSee('مؤسسة الباطن أ');

        // Audit log
        $this->assertGreaterThanOrEqual(10, WorkspaceActivity::where('product_id', $this->project->id)->count());
        $this->assertTrue(WorkspaceActivity::where('subject_type', 'rfi')->where('action', 'answered')->where('facility_id', $this->host->id)->exists());
    }
}
