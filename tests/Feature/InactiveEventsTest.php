<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\NotificationTemplate;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class InactiveEventsTest extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->makeChannel('email');
    }

    public function test_an_inactive_event_does_not_send(): void
    {
        $event = $this->makeEvent('order.shipped');
        $this->makeTemplate($event);
        $event->update(['is_active' => false]);

        Notifier::send($this->makeUser(), 'order.shipped');

        $this->assertDatabaseCount('notifier_notifications', 0);
    }

    public function test_an_event_registered_in_code_stops_when_switched_off_in_the_admin(): void
    {
        $event = $this->makeEvent('order.shipped');
        $template = $this->makeTemplate($event);
        Notifier::registerEvent('order.shipped', ['channels' => ['email'], 'template' => $template->name]);

        $event->update(['is_active' => false]);

        Notifier::send($this->makeUser(), 'order.shipped');

        $this->assertDatabaseCount('notifier_notifications', 0);
    }

    public function test_an_inactive_template_is_skipped_for_an_active_one(): void
    {
        $event = $this->makeEvent('order.shipped');
        NotificationTemplate::create([
            'name' => 'old',
            'event_key' => 'order.shipped',
            'subject' => 'Old subject',
            'content' => 'Old',
            'is_active' => false,
        ]);
        $this->makeTemplate($event, subject: 'New subject');

        Notifier::send($this->makeUser(), 'order.shipped');

        $this->assertDatabaseHas('notifier_notifications', ['subject' => 'New subject']);
        $this->assertDatabaseMissing('notifier_notifications', ['subject' => 'Old subject']);
    }

    public function test_an_inactive_template_named_in_code_does_not_send(): void
    {
        $event = $this->makeEvent('order.shipped');
        $template = $this->makeTemplate($event);
        $template->update(['is_active' => false]);
        Notifier::registerEvent('order.shipped', ['channels' => ['email'], 'template' => $template->name]);

        Notifier::send($this->makeUser(), 'order.shipped');

        $this->assertDatabaseCount('notifier_notifications', 0);
    }
}
