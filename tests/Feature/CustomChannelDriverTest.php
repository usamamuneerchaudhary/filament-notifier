<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Services\ChannelDriverFactory;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\EmailDriver;
use Usamamuneerchaudhary\Notifier\Tests\Fixtures\RecordingDriver;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class CustomChannelDriverTest extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingDriver::$sent = [];
    }

    public function test_a_custom_driver_registered_by_class_delivers(): void
    {
        Notifier::extend('telegram', RecordingDriver::class, 'Telegram');

        $user = $this->makeUser();
        $this->makeChannel('telegram');
        $this->makeTemplate($this->makeEvent('order.shipped', ['channels' => ['telegram']]));

        Notifier::sendNow($user, 'order.shipped', ['name' => 'Jane']);

        $notification = Notification::firstOrFail();

        $this->assertSame(NotificationStatus::Sent->value, $notification->status);
        $this->assertSame([$notification->id], RecordingDriver::$sent);
    }

    public function test_a_closure_driver_is_resolved_for_each_send(): void
    {
        $resolved = 0;

        Notifier::extend('telegram', function () use (&$resolved): RecordingDriver {
            $resolved++;

            return new RecordingDriver;
        });

        $this->assertInstanceOf(RecordingDriver::class, (new ChannelDriverFactory)->create('telegram'));
        $this->assertInstanceOf(RecordingDriver::class, (new ChannelDriverFactory)->create('telegram'));
        $this->assertSame(2, $resolved);
    }

    public function test_a_registered_driver_replaces_a_built_in_one(): void
    {
        Notifier::extend('sms', new RecordingDriver);

        $this->assertInstanceOf(RecordingDriver::class, (new ChannelDriverFactory)->create('sms'));
    }

    public function test_a_handler_that_is_not_a_driver_keeps_the_built_in_driver(): void
    {
        Notifier::registerChannel('email', new \stdClass);

        $this->assertInstanceOf(EmailDriver::class, (new ChannelDriverFactory)->create('email'));
    }

    public function test_custom_types_are_labelled_for_the_admin(): void
    {
        Notifier::extend('telegram', RecordingDriver::class, 'Telegram');
        Notifier::extend('whatsapp', RecordingDriver::class);

        $labels = ChannelDriverFactory::labels();

        $this->assertSame('Telegram', $labels['telegram']);
        $this->assertSame('Whatsapp', $labels['whatsapp']);
        $this->assertSame('Email', $labels['email']);
    }

    public function test_active_database_channels_are_listed_without_registering_them_at_boot(): void
    {
        $this->makeChannel('slack');
        $this->makeChannel('discord', active: false);

        $channels = Notifier::getRegisteredChannels();

        $this->assertContains('slack', $channels);
        $this->assertNotContains('discord', $channels);
    }
}
