<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\ChannelDriverInterface;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\RecordsFailureReason;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\ReportsFailureReason;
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

    public function test_a_plain_text_provider_error_is_recorded(): void
    {
        Http::fake(['hooks.slack.test/*' => Http::response('channel_not_found', 404, ['Content-Type' => 'text/plain'])]);

        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['slack']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertSame('Slack returned HTTP 404. channel_not_found', Notification::firstOrFail()->error);
    }

    public function test_an_html_error_page_is_recorded_as_plain_text(): void
    {
        Http::fake(['hooks.slack.test/*' => Http::response("<html><head><title>502</title></head><body>\n<h1>502 Bad Gateway</h1>\n</body></html>", 502, ['Content-Type' => 'text/html'])]);

        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['slack']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertSame('Slack returned HTTP 502. 502 502 Bad Gateway', Notification::firstOrFail()->error);
    }

    public function test_a_json_provider_error_is_recorded(): void
    {
        Http::fake(['discord.test/*' => Http::response(['message' => 'Unknown Webhook', 'code' => 10015], 404)]);

        $this->makeChannel('discord', ['webhook_url' => 'https://discord.test/api/webhooks/123/abc']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['discord']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertSame('Discord returned HTTP 404. Unknown Webhook', Notification::firstOrFail()->error);
    }

    public function test_a_connection_error_never_stores_or_logs_the_webhook_url(): void
    {
        $webhookUrl = 'https://hooks.slack.test/services/T000/B000/secret-token';

        Http::fake(['hooks.slack.test/*' => function () use ($webhookUrl): never {
            throw new ConnectionException("cURL error 28: Operation timed out after 3001 milliseconds for {$webhookUrl}");
        }]);
        Log::spy();

        $this->makeChannel('slack', ['webhook_url' => $webhookUrl]);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['slack']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $error = Notification::firstOrFail()->error;
        $this->assertStringNotContainsString('secret-token', $error);
        $this->assertStringContainsString('for [webhook URL]', $error);
        Log::shouldNotHaveReceived('error', [\Mockery::on(fn (string $message): bool => str_contains($message, 'secret-token'))]);
    }

    public function test_a_discord_connection_error_never_stores_the_webhook_url(): void
    {
        $webhookUrl = 'https://discord.test/api/webhooks/123/secret-token';

        Http::fake(['discord.test/*' => function () use ($webhookUrl): never {
            throw new ConnectionException("cURL error 6: Could not resolve host for {$webhookUrl}");
        }]);

        $this->makeChannel('discord', ['webhook_url' => $webhookUrl]);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['discord']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertStringNotContainsString('secret-token', Notification::firstOrFail()->error);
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

    public function test_a_shared_driver_instance_does_not_report_the_previous_sends_reason(): void
    {
        $driver = new class implements ChannelDriverInterface, ReportsFailureReason
        {
            use RecordsFailureReason;

            public static int $sends = 0;

            public function send(Notification $notification): bool
            {
                return ++self::$sends === 1 ? $this->failWith('The pager service is down.') : false;
            }

            public function validateSettings(array $settings): bool
            {
                return true;
            }
        };
        $driver::$sends = 0;

        Notifier::extend('pager', $driver);

        $this->makeChannel('pager');
        $this->makeTemplate($this->makeEvent('incident', ['channels' => ['pager']]));

        Notifier::sendNow($this->makeUser(), 'incident');
        Notifier::sendNow($this->makeUser(), 'incident');

        $this->assertSame(
            ['The pager service is down.', 'Driver failed to send notification'],
            Notification::orderBy('id')->pluck('error')->all(),
        );
    }

    public function test_an_html_error_page_is_recorded_without_its_css_and_scripts(): void
    {
        Http::fake(['hooks.slack.test/*' => Http::response('<html><head><style>body{margin:0}</style><script>var a = 1;</script></head><body><h1>Bad gateway</h1><p>Try later</p></body></html>', 502)]);

        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['slack']]));

        Notifier::sendNow($this->makeUser(), 'deploy');

        $this->assertSame('Slack returned HTTP 502. Bad gateway Try later', Notification::firstOrFail()->error);
    }

    public function test_the_sms_api_url_is_kept_out_of_errors_and_logs(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Timed out for https://sms.example.test/send?token=SECRET'));

        $this->makeChannel('sms', ['api_url' => 'https://SMS.example.test/send?token=SECRET', 'api_key' => 'key']);
        $this->makeTemplate($this->makeEvent('deploy', ['channels' => ['sms']]));

        Notifier::sendNow($this->makeUser(['phone' => '+15550100']), 'deploy');

        $this->assertSame('SMS request failed: cURL error 28: Timed out for [SMS API URL]', Notification::firstOrFail()->error);
        Log::shouldHaveReceived('error')->with('SMS notification failed: cURL error 28: Timed out for [SMS API URL]')->once();
    }
}
