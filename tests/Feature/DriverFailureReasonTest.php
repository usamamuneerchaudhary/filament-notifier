<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\ChannelDriverInterface;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class DriverFailureReasonTest extends UserTestCase
{
    public function test_a_missing_phone_number_is_recorded_as_the_error(): void
    {
        $this->makeChannel('sms', ['api_url' => 'https://sms.test', 'api_key' => 'key']);
        $this->makeTemplate($this->makeEvent('otp', ['channels' => ['sms']]));

        Notifier::sendNow($this->makeUser(), 'otp');

        $notification = Notification::firstOrFail();
        $this->assertSame(NotificationStatus::Failed->value, $notification->status);
        $this->assertSame('The recipient has no phone number.', $notification->error);
    }

    public function test_a_provider_error_response_is_recorded(): void
    {
        Http::fake(['hooks.slack.test/*' => Http::response(['message' => 'channel_not_found'], 404)]);

        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['slack']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertSame('Slack returned HTTP 404. channel_not_found', Notification::firstOrFail()->error);
    }

    public function test_a_custom_driver_without_a_reason_keeps_the_generic_message(): void
    {
        Notifier::extend('pager', new class implements ChannelDriverInterface
        {
            public function send(Notification $notification): bool
            {
                return false;
            }

            public function validateSettings(array $settings): bool
            {
                return true;
            }
        });

        $this->makeChannel('pager');
        $this->makeTemplate($this->makeEvent('incident', ['channels' => ['pager']]));

        Notifier::sendNow($this->makeUser(), 'incident');

        $this->assertSame('Driver failed to send notification', Notification::firstOrFail()->error);
    }
}
