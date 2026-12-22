<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeWorkRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_reminders_escalate_once_per_day_and_stop_after_completion(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 06:00 UTC'));
        $creator = $this->makeFacilityUser();
        $worker = $this->makeUser('facility');
        $worker->facilities()->attach($creator->facilities()->firstOrFail()->id);
        $elsewhere = $this->makeFacilityUser();
        $task = Task::create(['type' => 'site', 'status' => 'assigned', 'created_by' => $creator->id,
            'priority' => 'medium', 'deadline' => '2026-12-11']);
        $task->users()->attach([$worker->id, $elsewhere->id]);
        $run = fn () => $this->artisan('reminders:employee-work')->assertSuccessful();
        $run();
        $run();
        $this->assertCount(1, $worker->notifications()->get());
        $this->assertStringContainsString('غدا', $worker->notifications()->first()->data['message']);
        $this->assertSame(0, $creator->notifications()->count());
        $this->travel(1)->day();
        $run();
        $this->assertSame(2, $worker->notifications()->count());
        $this->travel(1)->day();
        $run();
        $run();
        $this->assertSame(3, $worker->notifications()->count());
        $this->assertTrue($creator->notifications()->sole()->data['urgent']);
        $this->assertSame(0, $elsewhere->notifications()->count());
        $this->actingAs($worker)->getJson(route('facility.notifications.feed'))->assertJsonPath('items.0.urgent', true);
        $task->update(['status' => 'done']);
        $this->travel(1)->day();
        $run();
        $this->assertSame(3, $worker->notifications()->count());
    }

    public function test_only_stale_pending_approval_is_reminded_during_daytime(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 16:00 UTC'));
        $owner = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $id = DB::table('approvals')->insertGetId(['facility_id' => $owner->facilities()->firstOrFail()->id,
            'approvable_type' => Task::class, 'approvable_id' => 1, 'requested_by' => $owner->id,
            'type' => 'purchase_order', 'status' => 'pending', 'updated_at' => now(), 'created_at' => now()]);
        $run = fn () => $this->artisan('reminders:employee-work')->assertSuccessful();
        $this->travel(16)->hours();
        $run();
        $this->assertSame(0, $owner->notifications()->count());
        $this->travel(8)->hours();
        $run();
        $this->assertSame(0, $owner->notifications()->count());
        $this->travel(16)->hours();
        $run();
        $run();
        $this->assertSame('approval.waiting', $owner->notifications()->sole()->type);
        $this->assertSame(0, $other->notifications()->count());
        DB::table('approvals')->where('id', $id)->update(['status' => 'approved']);
        $this->travel(1)->day();
        $run();
        $this->assertSame(1, $owner->notifications()->count());
    }
}
