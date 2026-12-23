<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature\Filament;

use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotificationSettings;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;
use Usamamuneerchaudhary\Notifier\Models\NotificationSetting;
use Usamamuneerchaudhary\Notifier\Tests\FilamentTestCase;

class NotificationSettingsTest extends FilamentTestCase
{
    #[DataProvider('invalidSettings')]
    public function test_it_rejects_an_invalid_value_and_saves_nothing(string $field, mixed $value): void
    {
        $this->makeChannel('email');
        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);

        Livewire::test(NotificationSettings::class)
            ->set("data.{$field}", $value)
            ->call('save')
            ->assertHasErrors("data.{$field}");

        $this->assertSame(0, NotificationSetting::count());
        $this->assertSame('https://hooks.slack.test/abc', NotificationChannel::where('type', 'slack')->firstOrFail()->settings['webhook_url']);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidSettings(): array
    {
        return [
            'blank minute limit' => ['rate_limiting.max_per_minute', ''],
            'zero minute limit' => ['rate_limiting.max_per_minute', 0],
            'text hour limit' => ['rate_limiting.max_per_hour', 'lots'],
            'negative user limit' => ['rate_limiting.max_per_user_per_day', -1],
            'zero retention' => ['analytics.retention_days', 0],
            'broken webhook URL' => ['channels.slack.webhook_url', 'not a url'],
        ];
    }

    public function test_it_saves_with_the_defaults_of_a_fresh_install(): void
    {
        Livewire::test(NotificationSettings::class)
            ->set('data.rate_limiting.max_per_minute', 5)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(5, (int) NotificationSetting::getRateLimiting()['max_per_minute']);
    }

    public function test_an_email_channel_without_a_from_address_can_be_saved(): void
    {
        $this->makeChannel('email');

        Livewire::test(NotificationSettings::class)->call('save')->assertHasNoErrors();

        $this->assertNull(NotificationChannel::firstOrFail()->settings['from_address'] ?? null);
    }

    public function test_switching_a_section_off_keeps_its_other_values(): void
    {
        $this->makeChannel('slack', ['webhook_url' => 'https://hooks.slack.test/abc']);
        NotificationSetting::set('rate_limiting', ['enabled' => true, 'max_per_minute' => 7], 'rate_limiting');

        Livewire::test(NotificationSettings::class)
            ->set('data.rate_limiting.enabled', false)
            ->set('data.channels.slack.enabled', false)
            ->call('save')
            ->assertHasNoErrors();

        $channel = NotificationChannel::firstOrFail();

        $this->assertFalse(NotificationSetting::getRateLimiting()['enabled']);
        $this->assertSame(7, (int) NotificationSetting::getRateLimiting()['max_per_minute']);
        $this->assertFalse($channel->is_active);
        $this->assertSame('https://hooks.slack.test/abc', $channel->settings['webhook_url']);
    }

    public function test_twilio_credentials_added_as_channel_settings_select_the_twilio_provider(): void
    {
        $this->makeChannel('sms', ['twilio_account_sid' => 'AC1', 'twilio_auth_token' => 'token', 'twilio_phone_number' => '+1']);

        Livewire::test(NotificationSettings::class)
            ->assertSet('data.channels.sms.provider', 'twilio')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('token', NotificationChannel::firstOrFail()->settings['twilio_auth_token']);
    }

    public function test_a_blank_limit_saved_by_an_earlier_version_uses_the_config_default(): void
    {
        Queue::fake();
        NotificationSetting::set('rate_limiting', ['enabled' => true, 'max_per_minute' => '', 'max_per_hour' => null], 'rate_limiting');
        $this->makeChannel('email');
        $this->makeTemplate($this->makeEvent());

        Notifier::send($this->makeUser(), 'order.shipped');

        $this->assertSame(1, Notification::count());
    }
}
