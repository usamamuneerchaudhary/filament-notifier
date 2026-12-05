<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Support\Facades\Http;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;

class DiscordDriver implements ChannelDriverInterface, ReportsFailureReason
{
    use RecordsFailureReason;

    public function send(Notification $notification): bool
    {
        $webhookUrl = null;

        try {
            $channel = NotificationChannel::where('type', 'discord')->first();

            if (! $channel || ! isset($channel->settings['webhook_url'])) {
                return $this->failWith('The Discord channel has no webhook_url.');
            }

            $settings = $channel->settings;
            $webhookUrl = (string) $settings['webhook_url'];

            // Discord webhook payload
            $payload = [
                'content' => $notification->subject,
                'embeds' => [
                    [
                        'title' => $notification->subject,
                        'description' => $notification->content,
                        'color' => $settings['color'] ?? 3447003, // Default blue color
                        'timestamp' => now()->toIso8601String(),
                    ],
                ],
            ];

            if (isset($settings['username'])) {
                $payload['username'] = $settings['username'];
            }

            if (isset($settings['avatar_url'])) {
                $payload['avatar_url'] = $settings['avatar_url'];
            }

            $response = Http::connectTimeout(3)->timeout(10)->post($webhookUrl, $payload);

            return $response->successful() ?: $this->failWithResponse('Discord', $response);
        } catch (\Exception $e) {
            $message = $this->redact($e->getMessage(), $webhookUrl);

            \Log::error('Discord notification failed: '.$message);

            return $this->failWith('Discord request failed: '.$message);
        }
    }

    public function validateSettings(array $settings): bool
    {
        return ! empty($settings['webhook_url'] ?? null);
    }
}
