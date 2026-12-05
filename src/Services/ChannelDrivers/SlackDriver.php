<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Support\Facades\Http;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;

class SlackDriver implements ChannelDriverInterface, ReportsFailureReason
{
    use RecordsFailureReason;

    public function send(Notification $notification): bool
    {
        $webhookUrl = null;

        try {
            $channel = NotificationChannel::where('type', 'slack')->first();

            if (! $channel || ! isset($channel->settings['webhook_url'])) {
                return $this->failWith('The Slack channel has no webhook_url.');
            }

            $webhookUrl = (string) $channel->settings['webhook_url'];

            $response = Http::connectTimeout(3)->timeout(10)->post($webhookUrl, [
                'text' => $notification->subject,
                'blocks' => [
                    [
                        'type' => 'section',
                        'text' => [
                            'type' => 'mrkdwn',
                            'text' => $notification->content,
                        ],
                    ],
                ],
            ]);

            return $response->successful() ?: $this->failWithResponse('Slack', $response);
        } catch (\Exception $e) {
            $message = $this->redact($e->getMessage(), $webhookUrl);

            \Log::error('Slack notification failed: '.$message);

            return $this->failWith('Slack request failed: '.$message);
        }
    }

    public function validateSettings(array $settings): bool
    {
        return ! empty($settings['webhook_url'] ?? null);
    }
}
