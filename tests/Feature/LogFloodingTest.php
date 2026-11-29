<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Services\ThrottledLogger;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

/**
 * Sending to many users used to write the same log line once per recipient.
 */
class LogFloodingTest extends UserTestCase
{
    /** @var list<MessageLogged> */
    protected array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->makeChannel('email');

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event;
        });
    }

    public function test_an_inactive_event_logs_once_for_a_whole_campaign(): void
    {
        $event = $this->makeEvent('order.shipped');
        $this->makeTemplate($event);
        $event->update(['is_active' => false]);

        foreach (range(1, 50) as $ignored) {
            Notifier::send($this->makeUser(), 'order.shipped');
        }

        $this->assertCount(1, $this->loggedContaining('is inactive; nothing was sent'));
    }

    public function test_a_channel_that_is_not_available_logs_once_not_once_per_user(): void
    {
        $event = $this->makeEvent('order.shipped', ['channels' => ['email', 'sms']]);
        $this->makeTemplate($event);

        foreach (range(1, 30) as $ignored) {
            Notifier::sendToChannel($this->makeUser(), 'order.shipped', 'sms');
        }

        $this->assertCount(1, $this->loggedContaining('Channel sms is not available'));
    }

    public function test_the_next_line_says_how_many_were_suppressed(): void
    {
        foreach (range(1, 5) as $ignored) {
            ThrottledLogger::log('warning', 'rate-limit-exceeded:global:daily', 'Rate limit exceeded: daily limit (100)');
        }

        $this->travel(301)->seconds();
        ThrottledLogger::log('warning', 'rate-limit-exceeded:global:daily', 'Rate limit exceeded: daily limit (100)');

        $lines = $this->loggedContaining('Rate limit exceeded');

        $this->assertCount(2, $lines);
        $this->assertArrayNotHasKey('suppressed_since_last_log', $lines[0]->context);
        $this->assertSame(4, $lines[1]->context['suppressed_since_last_log']);
    }

    public function test_different_messages_are_each_logged(): void
    {
        ThrottledLogger::log('info', 'inactive-event:a', 'Event a is inactive');
        ThrottledLogger::log('info', 'inactive-event:b', 'Event b is inactive');

        $this->assertCount(2, $this->loggedContaining('is inactive'));
    }

    public function test_a_throttle_of_0_logs_every_occurrence(): void
    {
        config()->set('notifier.logging.throttle', 0);

        foreach (range(1, 4) as $ignored) {
            ThrottledLogger::log('info', 'inactive-event:a', 'Event a is inactive');
        }

        $this->assertCount(4, $this->loggedContaining('Event a is inactive'));
    }

    /**
     * @return list<MessageLogged>
     */
    protected function loggedContaining(string $text): array
    {
        return array_values(array_filter($this->logged, fn (MessageLogged $event) => str_contains($event->message, $text)));
    }
}
