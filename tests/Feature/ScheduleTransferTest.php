<?php

namespace Tests\Feature;

use App\Models\PhaseDependency;
use App\Models\Product;
use App\Models\ProjectPhase;
use App\Models\User;
use App\Support\Schedule\ScheduleException;
use App\Support\Schedule\ScheduleReader;
use App\Support\Schedule\ScheduleWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** MS Project XML, Primavera XER and P6 XML: parsing, writing, and the import/export screens. */
class ScheduleTransferTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/Fixtures/schedule/' . $name));
    }

    private function names(array $parsed): array
    {
        return array_values(array_column($parsed['activities'], 'name'));
    }

    // ---- readers --------------------------------------------------------------------------

    public function test_reads_ms_project_xml(): void
    {
        $s = ScheduleReader::read($this->fixture('villa.mspdi.xml'));
        $this->assertSame('mspdi', $s['format']);
        $this->assertSame(['الحفر', 'القواعد', 'اللياسة', 'التسليم'], $this->names($s));   // summary rows are not activities
        $a = $s['activities'];
        $this->assertSame('الأعمال الإنشائية', $a['2']['wbs']);
        $this->assertSame('Finishing works', $a['5']['wbs']);
        $this->assertSame(['2026-01-18', '2026-02-05', 40], [$a['3']['start'], $a['3']['finish'], $a['3']['percent']]);
        $this->assertSame(['A-200', 'A-210'], $a['3']['boq_codes']);
        $this->assertTrue($a['6']['milestone']);
        $this->assertEquals(15.0, $a['3']['duration_days']);
        $this->assertContains(['pred' => '2', 'succ' => '3', 'type' => 'FS', 'lag_days' => 2], $s['links']);
        $this->assertContains(['pred' => '3', 'succ' => '5', 'type' => 'SS', 'lag_days' => 0], $s['links']);
        $this->assertContains(['pred' => '2', 'succ' => '5', 'type' => 'FF', 'lag_days' => 1], $s['links']);
        $this->assertNotEmpty(array_filter($s['warnings'], fn ($w) => str_contains($w, 'FF/SF')));
    }

    public function test_reads_primavera_xer(): void
    {
        $s = ScheduleReader::read($this->fixture('tower.xer'));
        $this->assertSame('xer', $s['format']);
        $this->assertSame('TOWER-A', $s['project']['name']);
        $this->assertSame(['صب أعمدة الدور الأول', 'صب سقف الدور الأول', 'انتهاء الهيكل'], $this->names($s));   // TT_WBS skipped
        $a = $s['activities'];
        $this->assertSame('الهيكل / الدور الأول', $a['9001']['wbs']);
        $this->assertSame([100, 36], [$a['9001']['percent'], $a['9002']['percent']]);
        $this->assertSame(['2026-02-15', '2026-03-05'], [$a['9002']['start'], $a['9002']['finish']]);
        $this->assertTrue($a['9003']['milestone']);
        $this->assertSame('A1010', $a['9002']['code']);
        $this->assertContains(['pred' => '9001', 'succ' => '9002', 'type' => 'FS', 'lag_days' => 2], $s['links']);
        $this->assertContains(['pred' => '9002', 'succ' => '9003', 'type' => 'SF', 'lag_days' => 0], $s['links']);
    }

    public function test_reads_xer_in_arabic_windows_codepage(): void
    {
        $cp = iconv('UTF-8', 'CP1256', $this->fixture('tower.xer'));
        $this->assertFalse(mb_check_encoding($cp, 'UTF-8'));
        $this->assertSame('صب سقف الدور الأول', ScheduleReader::read($cp)['activities']['9002']['name']);
    }

    public function test_reads_p6_xml(): void
    {
        $s = ScheduleReader::read($this->fixture('mall.p6.xml'));
        $this->assertSame('p6xml', $s['format']);
        $this->assertSame(['أساسات', 'تمديدات كهرباء'], $this->names($s));   // level of effort skipped
        $this->assertSame(60, $s['activities']['71']['percent']);            // 0.6 fraction → 60%
        $this->assertSame('الأعمال المدنية / الكهروميكانيك', $s['activities']['72']['wbs']);
        $this->assertSame([['pred' => '71', 'succ' => '72', 'type' => 'SS', 'lag_days' => 5]], $s['links']);
    }

    public function test_rejects_unknown_and_unsafe_files(): void
    {
        foreach (['hello world', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><Project xmlns="http://schemas.microsoft.com/project"><Tasks>&a;</Tasks></Project>'] as $bad) {
            try {
                ScheduleReader::read($bad);
                $this->fail('accepted: ' . substr($bad, 0, 20));
            } catch (ScheduleException) {
                $this->assertTrue(true);
            }
        }
    }

    // ---- writers (each format read back) ---------------------------------------------------

    public function test_every_format_round_trips(): void
    {
        $source = ScheduleReader::read($this->fixture('villa.mspdi.xml'));
        foreach (array_keys(ScheduleWriter::FORMATS) as $format) {
            $back = ScheduleReader::read(ScheduleWriter::write($format, $source));
            $this->assertSame($format, $back['format']);
            $this->assertSame($this->names($source), $this->names($back), $format);
            $strip = fn ($s) => array_values(array_map(fn ($a) => [$a['start'], $a['finish'], $a['percent'], $a['milestone'], $a['wbs']], $s['activities']));
            $this->assertSame($strip($source), $strip($back), $format);
            $links = fn ($s) => array_map(fn ($l) => [$s['activities'][$l['pred']]['name'], $s['activities'][$l['succ']]['name'], $l['type'], $l['lag_days']], $s['links']);
            $this->assertEqualsCanonicalizing($links($source), $links($back), $format);
        }
        // BOQ codes travel in MS Project's Text1
        $this->assertSame(['A-200', 'A-210'], ScheduleReader::read(ScheduleWriter::write('mspdi', $source))['activities']['2']['boq_codes']);
    }

    // ---- screens ---------------------------------------------------------------------------

    private function project(User $owner): Product
    {
        $facility = $owner->facilities()->firstOrFail();
        $cityId = DB::table('cities')->insertGetId(['name' => 'R', 'slug' => 'r-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $p = new Product();
        $p->forceFill(['facility_id' => $facility->id, 'owner_user_id' => $owner->id, 'city_id' => $cityId, 'is_active' => true])->save();
        foreach (['A-200' => 10, 'A-210' => 20] as $code => $sort) {
            DB::table('boq_items')->insert(['facility_id' => $facility->id, 'product_id' => $p->id, 'code' => $code, 'quantity' => 1, 'unit_rate' => 1, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $p;
    }

    private function owner(): User
    {
        $u = $this->makeFacilityUser();
        $f = $u->facilities()->first();
        $categoryId = DB::table('facility_categories')->insertGetId(['name' => 'Contracting', 'platform_mode' => 'contracting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $f->update(['owner_user_id' => $u->id, 'facility_category_id' => $categoryId]);

        return $u;
    }

    private function upload(Product $p, string $fixture)
    {
        $file = UploadedFile::fake()->createWithContent($fixture, $this->fixture($fixture));
        $res = $this->post(route('facility.projects.phases.schedule-import', $p), ['file' => $file, 'encoding' => 'auto']);
        $res->assertRedirect();
        preg_match('#/import/([A-Za-z0-9]{24})#', $res->headers->get('Location'), $m);

        return $m[1];
    }

    public function test_import_preview_commit_then_reimport_updates_same_phases(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $p = $this->project($owner);

        $token = $this->upload($p, 'villa.mspdi.xml');
        $this->get(route('facility.projects.phases.schedule-preview', [$p, $token]))->assertOk()->assertSee('القواعد')->assertSee('A-210');
        $this->assertSame(0, ProjectPhase::where('product_id', $p->id)->count());   // nothing saved by the preview

        $map = ['2' => 'new', '3' => 'new', '5' => 'new', '6' => 'new'];
        $this->post(route('facility.projects.phases.schedule-commit', [$p, $token]), ['map' => $map, 'link_boq' => 1])
            ->assertRedirect(route('facility.projects.commercial', [$p, 'tab' => 'schedule']));

        $phases = ProjectPhase::where('product_id', $p->id)->with('translations')->get()->keyBy(fn ($ph) => $ph->tr('name'));
        $this->assertCount(4, $phases);
        $this->assertSame('2026-01-18', $phases['القواعد']->start_date->toDateString());
        $this->assertSame(40, (int) $phases['القواعد']->progress);
        $deps = PhaseDependency::whereIn('phase_id', $phases->pluck('id'))->get();
        $this->assertCount(4, $deps);
        $this->assertSame('SS', PhaseDependency::where('phase_id', $phases['اللياسة']->id)->where('predecessor_id', $phases['القواعد']->id)->value('type'));
        $this->assertSame('FS', PhaseDependency::where('phase_id', $phases['اللياسة']->id)->where('predecessor_id', $phases['الحفر']->id)->value('type'));   // FF stored as FS here
        $this->assertSame(2, (int) PhaseDependency::where('phase_id', $phases['القواعد']->id)->value('lag_days'));
        $this->assertSame(2, DB::table('phase_boq_items')->where('phase_id', $phases['القواعد']->id)->count());

        // export keeps the original FF type and the planner's codes
        $xml = $this->get(route('facility.projects.phases.schedule-export', [$p, 'mspdi']))->assertOk()->assertHeader('content-disposition')->getContent();
        $back = ScheduleReader::read($xml);
        $this->assertEqualsCanonicalizing(['FS', 'FF', 'FS', 'SS'], collect($back['links'])->pluck('type')->all());
        foreach (['xer', 'p6xml'] as $f) {
            $this->assertCount(4, ScheduleReader::read($this->get(route('facility.projects.phases.schedule-export', [$p, $f]))->assertOk()->getContent())['activities']);
        }

        // the same file again: suggested mapping points at the existing phases, nothing duplicates
        $token = $this->upload($p, 'villa.mspdi.xml');
        $mapping = $this->get(route('facility.projects.phases.schedule-preview', [$p, $token]))->viewData('mapping');
        $this->assertSame((string) $phases['الحفر']->id, $mapping['2']);
        $this->post(route('facility.projects.phases.schedule-commit', [$p, $token]), ['map' => $mapping]);
        $this->assertSame(4, ProjectPhase::where('product_id', $p->id)->count());
        $this->assertSame(4, PhaseDependency::whereIn('phase_id', $phases->pluck('id'))->count());
    }

    public function test_cannot_import_into_or_export_another_companys_project(): void
    {
        $owner = $this->owner();
        $p = $this->project($owner);
        $intruder = $this->owner();
        $this->actingAs($intruder);
        $file = UploadedFile::fake()->createWithContent('v.xml', $this->fixture('villa.mspdi.xml'));
        $this->post(route('facility.projects.phases.schedule-import', $p), ['file' => $file])->assertNotFound();
        $this->get(route('facility.projects.phases.schedule-export', [$p, 'xer']))->assertNotFound();
        // a phase id of another project cannot be targeted
        $this->actingAs($owner);
        $other = $this->project($owner);
        $foreign = ProjectPhase::create(['facility_id' => $other->facility_id, 'product_id' => $other->id, 'start_date' => '2026-01-01', 'end_date' => '2026-01-02']);
        $token = $this->upload($p, 'villa.mspdi.xml');
        $this->post(route('facility.projects.phases.schedule-commit', [$p, $token]), ['map' => ['2' => (string) $foreign->id]])->assertSessionHas('error');
        $this->assertSame(0, ProjectPhase::where('product_id', $p->id)->count());
    }
}
