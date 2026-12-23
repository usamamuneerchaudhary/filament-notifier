<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Support\Facades\Http;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;

class SmsDriver implements ChannelDriverInterface, ProvidesDeliveryReference, ReportsFailureReason
{
    use RecordsFailureReason;

    protected ?string $messageId = null;

    public function send(Notification $notification): bool
    {
        $apiUrl = null;

        try {
            $channel = NotificationChannel::where('type', 'sms')->first();

            if (! $channel) {
                return $this->failWith('The SMS channel is not configured.');
            }

            $user = $notification->user;
            if (! $user) {
                return $this->failWith('The notification has no recipient.');
            }

            if (! $user->phone) {
                return $this->failWith('The recipient has no phone number.');
            }

            $settings = $channel->settings;
            $apiUrl = $settings['api_url'] ?? null;

            if (isset($settings['twilio_account_sid']) && isset($settings['twilio_auth_token'])) {
                return $this->sendViaTwilio($notification, $settings, $user->phone);
            }

            return $this->sendViaGenericApi($notification, $settings, $user->phone);
        } catch (\Exception $e) {
            $message = $this->redact($e->getMessage(), $apiUrl, '[SMS API URL]');

            \Log::error('SMS notification failed: '.$message);

            return $this->failWith('SMS request failed: '.$message);
        }
    }

    protected function sendViaTwilio(Notification $notification, array $settings, string $phone): bool
    {
        $payload = [
            'To' => $phone,
            'From' => $settings['twilio_phone_number'],
            'Body' => $notification->content,
        ];

        if (config('notifier.webhooks.enabled', true)) {
            $payload['StatusCallback'] = url(config('notifier.webhooks.prefix', 'notifier/webhooks').'/twilio');
        }

        $response = Http::asForm()
            ->connectTimeout(3)
            ->timeout(10)
            ->withBasicAuth($settings['twilio_account_sid'], $settings['twilio_auth_token'])
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$settings['twilio_account_sid']}/Messages.json", $payload);

        $sid = $response->json('sid');
        $this->messageId = is_string($sid) ? $sid : null;

        return $response->successful() ?: $this->failWithResponse('Twilio', $response);
    }

    protected function sendViaGenericApi(Notification $notification, array $settings, string $phone): bool
    {
        if (! isset($settings['api_url']) || ! isset($settings['api_key'])) {
            return $this->failWith('The SMS channel needs Twilio credentials, or api_url and api_key.');
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.$settings['api_key'],
            'Content-Type' => 'application/json',
        ])->connectTimeout(3)->timeout(10)->post($settings['api_url'], [
            'to' => $phone,
            'message' => $notification->content,
        ]);

        return $response->successful() ?: $this->failWithResponse('The SMS API', $response);
    }

    public function deliveryReference(): ?string
    {
        return $this->messageId;
    }

    public function validateSettings(array $settings): bool
    {
        // Check for either Twilio settings or generic API settings
        $hasTwilio = ! empty($settings['twilio_account_sid'] ?? null) &&
                    ! empty($settings['twilio_auth_token'] ?? null) &&
                    ! empty($settings['twilio_phone_number'] ?? null);

        $hasGenericApi = ! empty($settings['api_url'] ?? null) &&
                        ! empty($settings['api_key'] ?? null);

        return $hasTwilio || $hasGenericApi;
    }
}
