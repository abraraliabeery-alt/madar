<?php

namespace Tests\Feature;

use App\Models\AccountingEntry;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\User;
use App\Support\Dedicated\CompanyExporter;
use App\Support\Dedicated\CompanyImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Company export → wipe → import round trip, integrity checks, and the one-company lock. */
class DedicatedInstanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Facility $facility;
    private Facility $other;
    private array $dirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->owner = $this->makeFacilityUser();
        $this->facility = $this->owner->facilities()->firstOrFail();
        $this->facility->update(['owner_user_id' => $this->owner->id]);
        DB::table('facilities')->where('id', $this->facility->id)->update(['logo' => 'facilities/logos/acme.png']);
        Storage::disk('public')->put('facilities/logos/acme.png', 'PNGDATA');
        $this->seedLedger($this->facility, $this->owner);

        $otherOwner = $this->makeFacilityUser();
        $this->other = $otherOwner->facilities()->firstOrFail();
        $this->other->update(['owner_user_id' => $otherOwner->id]);
        $this->seedLedger($this->other, $otherOwner);
    }

    protected function tearDown(): void
    {
        foreach ($this->dirs as $d) {
            File::deleteDirectory($d);
        }
        parent::tearDown();
    }

    private function seedLedger(Facility $f, User $u): void
    {
        if (!ChartOfAccount::where('facility_id', $f->id)->exists()) {
            ChartOfAccount::createDefaultAccounts($f->id, $u->id);
        }
        $acc = fn ($code) => ChartOfAccount::where('facility_id', $f->id)->where('account_code', $code)->value('id');
        \App\Models\AccountingPeriod::firstOrCreate(['facility_id' => $f->id, 'period_name' => 'FY2026'], [
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'period_type' => 'yearly', 'status' => 'open', 'is_current' => true, 'created_by' => $u->id]);
        AccountingEntry::createDoubleEntry($acc('1200'), $acc('3100'), 50000, 'رأس مال', $f->id, null, 'manual', null, null, null, $u->id, '2026-02-01');
        AccountingEntry::createDoubleEntry($acc('1200'), $acc('4100'), 1234.56, "مبيعات \"خاصة\"\nسطر", $f->id, null, 'manual', null, null, null, $u->id, '2026-03-01');
    }

    private function tmp(): string
    {
        return $this->dirs[] = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aqar-export-test-' . bin2hex(random_bytes(4));
    }

    /** Removes the company's own rows (not the shared users / cities), as an empty instance would be. */
    private function wipeCompany(array $manifest): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($manifest['tables'] as $t => $info) {
            if ($info['role'] === 'parent') {
                continue;
            }
            $ids = [];
            foreach (file($this->dirs[0] . '/data/' . $t . '.jsonl') as $line) {
                $row = json_decode($line, true);
                if (isset($row['id'])) {
                    $ids[] = $row['id'];
                } else {
                    DB::table($t)->where($row)->delete();
                }
            }
            foreach (array_chunk($ids, 500) as $chunk) {
                DB::table($t)->whereIn('id', $chunk)->delete();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function snapshot(int $facilityId): array
    {
        return [
            'entries' => AccountingEntry::where('facility_id', $facilityId)->orderBy('id')->get()->map->only(['id', 'account_id', 'entry_type', 'amount', 'description', 'entry_date'])->all(),
            'accounts' => ChartOfAccount::where('facility_id', $facilityId)->count(),
            'members' => DB::table('facility_user')->where('facility_id', $facilityId)->pluck('user_id')->all(),
        ];
    }

    public function test_dry_run_counts_only_this_company(): void
    {
        $r = (new CompanyExporter($this->facility->id))->dryRun();
        $this->assertSame(4, $r['tables']['accounting_entries']['rows']);
        $this->assertSame('parent', $r['tables']['users']['role']);
        $this->assertSame([], $r['dangling']);
    }

    public function test_export_wipe_import_round_trip_restores_everything(): void
    {
        $before = $this->snapshot($this->facility->id);
        $otherBefore = $this->snapshot($this->other->id);
        $dir = $this->tmp();
        $m = (new CompanyExporter($this->facility->id))->export($dir);

        $this->assertSame(4, $m['tables']['accounting_entries']['rows']);
        $this->assertCount(1, $m['files'], json_encode($m['files']));
        $this->assertSame(['facilities/logos/acme.png', hash('sha256', 'PNGDATA')], [$m['files'][0]['path'], $m['files'][0]['sha256']]);
        $exportedEntries = array_map(fn ($l) => json_decode($l, true)['facility_id'], file($dir . '/data/accounting_entries.jsonl'));
        $this->assertSame([$this->facility->id], array_values(array_unique($exportedEntries)));   // nothing from the other company

        $this->wipeCompany($m);
        Storage::disk('public')->delete('facilities/logos/acme.png');
        $this->assertNull(Facility::find($this->facility->id));

        // dry run: everything checked, nothing written
        $dry = (new CompanyImporter($dir))->import(dryRun: true);
        $this->assertSame([], $dry['errors']);
        $this->assertFalse($dry['committed']);
        $this->assertNull(Facility::find($this->facility->id));

        $r = (new CompanyImporter($dir))->import();
        $this->assertSame([], $r['errors']);
        $this->assertTrue($r['committed']);
        $this->assertSame(4, $r['tables']['accounting_entries']['inserted']);
        $this->assertGreaterThan(0, $r['tables']['users']['identical']);   // shared rows already here are skipped
        $this->assertSame(1, $r['files']);
        $this->assertSame('PNGDATA', Storage::disk('public')->get('facilities/logos/acme.png'));
        $this->assertEquals($before, $this->snapshot($this->facility->id));
        $this->assertEquals($otherBefore, $this->snapshot($this->other->id));

        // byte-identical when exported again
        $again = (new CompanyExporter($this->facility->id))->export($this->tmp());
        foreach ($m['tables'] as $t => $info) {
            $this->assertSame($info['sha256'], $again['tables'][$t]['sha256'] ?? null, $t);
        }

        // running the import twice changes nothing
        $twice = (new CompanyImporter($dir))->import();
        $this->assertSame([], $twice['errors']);
        $this->assertSame(0, array_sum(array_column($twice['tables'], 'inserted')));
    }

    public function test_import_refuses_altered_packages_and_conflicting_rows(): void
    {
        $dir = $this->tmp();
        $m = (new CompanyExporter($this->facility->id))->export($dir);

        // a user with the same id but different data here: nothing is written
        $this->wipeCompany($m);
        $this->owner->forceFill(['email' => 'someone.else@test.local'])->saveQuietly();
        $r = (new CompanyImporter($dir))->import();
        $this->assertFalse($r['committed']);
        $this->assertStringContainsString('users #' . $this->owner->id, implode(' ', $r['errors']));
        $this->assertNull(Facility::find($this->facility->id));

        // edited data file
        file_put_contents($dir . '/data/accounting_entries.jsonl', str_replace('50000', '90000', file_get_contents($dir . '/data/accounting_entries.jsonl')));
        $r = (new CompanyImporter($dir))->verify();
        $this->assertStringContainsString('Checksum mismatch', implode(' ', $r['errors']));

        // another APP_KEY
        $dir2 = $this->tmp();
        $this->owner->forceFill(['email' => 'owner.back@test.local'])->saveQuietly();
        (new CompanyExporter($this->other->id))->export($dir2);
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $r = (new CompanyImporter($dir2))->verify();
        $this->assertStringContainsString('APP_KEY', implode(' ', $r['errors']));
        $this->assertSame([], (new CompanyImporter($dir2))->verify(allowKeyMismatch: true)['errors']);
    }

    public function test_commands_export_zip_and_import_dry_run(): void
    {
        $dir = $this->tmp();
        $this->artisan('facility:export', ['facility' => $this->facility->id, '--dry-run' => true])->assertSuccessful();
        $this->artisan('facility:export', ['facility' => $this->facility->id, '--dir' => $dir, '--zip' => true])->assertSuccessful();
        $this->dirs[] = $dir . '.zip';
        $this->assertFileExists($dir . '.zip');
        $this->artisan('facility:import', ['path' => $dir . '.zip', '--dry-run' => true])
            ->expectsOutputToContain('Dry run passed')->assertSuccessful();
    }

    public function test_dedicated_mode_locks_the_instance_to_one_company(): void
    {
        config(['dedicated.facility_id' => $this->facility->id]);
        // The fixtures need two companies. Boot the dedicated rules after selecting the one to keep.
        $this->app->getProvider(\App\Providers\DedicatedInstanceServiceProvider::class)->boot();

        $this->get(route('register'))->assertNotFound();
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('public.about'))->assertNotFound();
        $this->get(route('facility.site.home', $this->other->id))->assertNotFound();
        $this->assertNotSame(404, $this->get(route('facility.site.home', $this->facility->id))->status());
        $this->postJson('/api/v1/register', ['name' => 'x'])->assertNotFound();

        $this->actingAs($this->owner)->get(route('facility.onboarding.create'))->assertNotFound();
        $this->get('/')->assertRedirect(route('facility.dashboard'));

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.facilities.index'))->assertNotFound();
        $this->assertNotSame(404, $this->get(route('admin.dashboard'))->status());

        $this->expectException(\DomainException::class);
        Facility::create(['name' => 'Second', 'slug' => 'second-' . uniqid(), 'is_active' => true]);
    }

    public function test_normal_mode_is_unchanged(): void
    {
        config(['dedicated.facility_id' => null]);
        $this->assertNotSame(404, $this->get(route('public.about'))->status());
        $this->assertNotNull(Facility::create(['name' => 'Second', 'slug' => 'second-' . uniqid(), 'is_active' => true])->id);
    }
}
