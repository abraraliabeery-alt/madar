<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Notifications\GenericNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmployeeDeviceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_assignment_updates_personal_feed_once(): void
    {
        $owner = $this->makeFacilityUser();
        $staff = $this->makeUser('facility');
        $staff->facilities()->attach($owner->facilities()->first()->id);
        $other = $this->makeFacilityUser();
        $task = ['type' => 'follow_up', 'priority' => 'high', 'status' => 'assigned', 'assignees' => [$staff->id]];
        $this->actingAs($owner)->post(route('facility.tasks.store'), $task)->assertSessionHasNoErrors();
        $record = Task::sole();
        $this->put(route('facility.tasks.update', $record), $task)->assertSessionHasNoErrors();
        $this->actingAs($staff)->getJson(route('facility.notifications.feed'))->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('items.0.url', route('facility.tasks.show', $record));
        $this->get(route('facility.notifications'))->assertOk()->assertSee('employee-live-alert')->assertSee('employee-device-toggle');
        $this->actingAs($other)->getJson(route('facility.notifications.feed'))->assertJsonPath('count', 0);
    }

    public function test_device_delivery_retries_deduplicates_and_removes_expired_devices(): void
    {
        $user = $this->makeFacilityUser();
        $this->artisan('notifications:prepare-device-key')->assertSuccessful();
        $endpoint = 'https://fcm.googleapis.com/fcm/send/example-fixture';
        $this->actingAs($user)->postJson(route('facility.notifications.device'), ['endpoint' => $endpoint])->assertNoContent();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::sequence()->push('', 503)->push('', 201)->push('', 410)]);
        $user->notify(new GenericNotification('fixture', 'First'));
        $this->artisan('notifications:deliver-devices')->assertSuccessful();
        $this->artisan('notifications:deliver-devices')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->artisan('notifications:deliver-devices')->assertSuccessful();
        $this->artisan('notifications:deliver-devices')->assertSuccessful();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('TTL', '3600')
            && str_starts_with($request->header('Authorization')[0], 'vapid t=') && $request->body() === '');
        $user->notify(new GenericNotification('fixture', 'Second'));
        $this->artisan('notifications:deliver-devices')->assertSuccessful();
        $this->assertDatabaseCount('employee_push_devices', 0);
    }
}
