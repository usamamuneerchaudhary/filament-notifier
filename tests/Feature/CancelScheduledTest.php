<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class CancelScheduledTest extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->makeChannel('email');
        $this->makeTemplate($this->makeEvent('trial.ending', ['channels' => ['email']]));
        $this->makeTemplate($this->makeEvent('weekly.digest', ['channels' => ['email']]));
    }

    public function test_it_cancels_the_users_scheduled_notifications(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        Notifier::schedule($user, 'trial.ending', now()->addDays(3));
        Notifier::schedule($user, 'weekly.digest', now()->addWeek());
        Notifier::schedule($other, 'trial.ending', now()->addDays(3));
        Notifier::send($user, 'trial.ending');

        $this->assertSame(2, Notifier::cancelScheduled($user));

        $this->assertSame(2, Notification::where('status', NotificationStatus::Cancelled->value)->count());
        $this->assertSame(2, Notification::where('status', NotificationStatus::Pending->value)->count());
        $this->assertSame(0, Notification::where('user_id', $other->id)->where('status', NotificationStatus::Cancelled->value)->count());
    }

    public function test_it_can_cancel_one_event_only(): void
    {
        $user = $this->makeUser();

        Notifier::schedule($user, 'trial.ending', now()->addDays(3));
        Notifier::schedule($user, 'weekly.digest', now()->addWeek());

        $this->assertSame(1, Notifier::cancelScheduled($user, 'trial.ending'));
        $this->assertSame(
            NotificationStatus::Pending->value,
            Notification::where('event_key', 'weekly.digest')->value('status'),
        );
    }

    public function test_the_fake_drops_cancelled_scheduled_sends(): void
    {
        $fake = Notifier::fake();
        $user = $this->makeUser();

        Notifier::schedule($user, 'trial.ending', now()->addDays(3));
        Notifier::send($user, 'weekly.digest');

        $this->assertSame(1, Notifier::cancelScheduled($user));

        $fake->assertCancelled('trial.ending');
        $fake->assertNotSent('trial.ending');
        $fake->assertSent('weekly.digest');
    }
}
