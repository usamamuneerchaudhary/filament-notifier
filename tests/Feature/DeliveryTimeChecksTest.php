<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Events\NotificationStatusUpdated;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Jobs\SendNotificationJob;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;
use Usamamuneerchaudhary\Notifier\Services\PreferenceService;
use Usamamuneerchaudhary\Notifier\Services\RateLimitingService;
use Usamamuneerchaudhary\Notifier\Tests\Fixtures\User;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class DeliveryTimeChecksTest extends UserTestCase
{
    private User $user;

    private NotificationEvent $event;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Mail::fake();

        $this->user = $this->makeUser();
        $this->makeChannel('email', ['from_address' => 'noreply@example.com']);
        $this->event = $this->makeEvent('reminder', ['channels' => ['email']]);
        $this->makeTemplate($this->event);

        Notifier::schedule($this->user, 'reminder', now()->addWeek());
    }

    public function test_an_unsubscribe_after_scheduling_cancels_the_send(): void
    {
        app(PreferenceService::class)->setChannelEnabled($this->user->id, $this->event, 'email', false);

        $this->deliver();

        $notification = Notification::firstOrFail();
        $this->assertSame(NotificationStatus::Cancelled->value, $notification->status);
        $this->assertStringContainsString('recipient turned this channel off', $notification->error);
        Mail::assertNothingOutgoing();
    }

    public function test_switching_the_event_off_cancels_pending_sends(): void
    {
        $this->event->update(['is_active' => false]);

        $this->deliver();

        $this->assertSame(NotificationStatus::Cancelled->value, Notification::firstOrFail()->status);
    }

    public function test_switching_the_channel_off_cancels_pending_sends(): void
    {
        NotificationChannel::where('type', 'email')->update(['is_active' => false]);

        $this->deliver();

        $this->assertSame(NotificationStatus::Cancelled->value, Notification::firstOrFail()->status);
    }

    public function test_a_notification_that_is_still_wanted_is_sent(): void
    {
        $this->deliver();

        $this->assertSame(NotificationStatus::Sent->value, Notification::firstOrFail()->status);
    }

    public function test_a_cancelled_notification_is_never_sent(): void
    {
        Notification::firstOrFail()->cancel('Not needed');

        $this->deliver();

        $notification = Notification::firstOrFail();
        $this->assertSame(NotificationStatus::Cancelled->value, $notification->status);
        $this->assertSame('Not needed', $notification->error);
    }

    public function test_a_cancel_that_lands_while_the_worker_is_checking_wins(): void
    {
        $notification = Notification::firstOrFail();

        $this->app->instance(RateLimitingService::class, new class($notification) extends RateLimitingService
        {
            public function __construct(private Notification $notification) {}

            public function attempt(mixed $userId = null, ?string $channel = null): ?int
            {
                $this->notification->cancel('Cancelled while the worker was checking.');

                return null;
            }
        });

        (new SendNotificationJob($notification->id, true))->handle();

        $notification->refresh();
        $this->assertSame(NotificationStatus::Cancelled->value, $notification->status);
        $this->assertSame('Cancelled while the worker was checking.', $notification->error);
        Mail::assertNothingOutgoing();
    }

    public function test_only_pending_notifications_can_be_cancelled(): void
    {
        Event::fake([NotificationStatusUpdated::class]);

        $notification = Notification::firstOrFail();

        $this->assertTrue($notification->cancel());
        $this->assertFalse($notification->cancel());

        $notification->update(['status' => NotificationStatus::Sent->value]);
        $this->assertFalse($notification->fresh()->cancel());

        Event::assertDispatchedTimes(NotificationStatusUpdated::class, 1);
    }

    private function deliver(): void
    {
        (new SendNotificationJob(Notification::firstOrFail()->id))->handle();
    }
}
