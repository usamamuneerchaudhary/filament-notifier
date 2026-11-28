<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Jobs\SendNotificationJob;
use Usamamuneerchaudhary\Notifier\Services\RateLimitingService;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class ScheduledRateLimitTest extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config()->set('notifier.settings.rate_limiting.max_per_minute', 1);

        $this->makeChannel('email');
        $this->makeTemplate($this->makeEvent('reminder', ['channels' => ['email']]));
    }

    public function test_scheduling_does_not_use_up_rate_limit_slots(): void
    {
        $user = $this->makeUser();

        Notifier::schedule($user, 'reminder', now()->addWeek());
        Notifier::schedule($user, 'reminder', now()->addWeek());

        $this->assertDatabaseCount('notifier_notifications', 2);
        $this->assertSame(0, app(RateLimitingService::class)->getCurrentCount('minute'));
    }

    public function test_a_scheduled_job_waits_for_a_slot_and_does_not_expire_before_it_runs(): void
    {
        $sendAt = now()->addWeek();

        Notifier::schedule($this->makeUser(), 'reminder', $sendAt);

        Queue::assertPushed(SendNotificationJob::class, function (SendNotificationJob $job) use ($sendAt): bool {
            return $job->retryUntil() !== null
                && $job->retryUntil()->getTimestamp() > $sendAt->getTimestamp();
        });
    }

    public function test_immediate_sends_still_take_a_slot_when_queued(): void
    {
        Notifier::send($this->makeUser(), 'reminder');
        Notifier::send($this->makeUser(), 'reminder');

        $this->assertDatabaseCount('notifier_notifications', 1);
    }
}
