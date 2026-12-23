<?php

namespace Usamamuneerchaudhary\Notifier\Services\ChannelDrivers;

use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;
use Usamamuneerchaudhary\Notifier\Services\AnalyticsService;
use Usamamuneerchaudhary\Notifier\Services\TemplateRenderingService;
use Usamamuneerchaudhary\Notifier\Services\UnsubscribeService;

class EmailDriver implements ChannelDriverInterface, ProvidesDeliveryReference, ReportsFailureReason
{
    use RecordsFailureReason;

    /**
     * Where the notification's data records whether its content was rendered as HTML or as plain text.
     */
    public const FORMAT_KEY = '_content_format';

    protected ?string $messageId = null;

    public function send(Notification $notification): bool
    {
        try {
            $channel = NotificationChannel::where('type', 'email')->first();
            $user = $notification->user;

            if (! $user) {
                return $this->failWith('The notification has no recipient.');
            }

            if (! $user->email) {
                return $this->failWith('The recipient has no email address.');
            }

            $settings = $channel->settings ?? [];
            $fromAddress = $settings['from_address'] ?? config('mail.from.address', 'noreply@example.com');
            $fromName = $settings['from_name'] ?? config('mail.from.name', 'Notification');

            $content = (string) $notification->content;
            $isHtml = $this->isHtml($notification);
            $trackingPixel = '';
            $trackingToken = $notification->data['tracking_token'] ?? null;

            if ($trackingToken) {
                $analyticsService = app(AnalyticsService::class);
                if ($analyticsService->isOpenTrackingEnabled()) {
                    $trackingPixel = $analyticsService->generateTrackingPixel($trackingToken);
                }
            }

            $unsubscribeUrl = app(UnsubscribeService::class)->urlFor($user, $notification->event_key);

            $configureMessage = function (Message $message) use ($notification, $user, $fromAddress, $fromName, $unsubscribeUrl) {
                $message->to($user->email)
                    ->subject($notification->subject)
                    ->from($fromAddress, $fromName);

                if ($unsubscribeUrl) {
                    $headers = $message->getHeaders();
                    $headers->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>");
                    $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                }
            };

            $sentMessage = match (true) {
                $isHtml => Mail::html($content.$trackingPixel, $configureMessage),
                $trackingPixel !== '' => Mail::send([
                    'html' => new HtmlString(nl2br(e($content)).$trackingPixel),
                    'raw' => $content,
                ], [], $configureMessage),
                default => Mail::raw($content, $configureMessage),
            };

            $this->messageId = $sentMessage instanceof SentMessage
                ? $this->normalizeMessageId($sentMessage->getMessageId())
                : null;

            return true;
        } catch (\Exception $e) {
            Log::error('Email notification failed: '.$e->getMessage());

            return $this->failWith('The mailer failed: '.$e->getMessage());
        }
    }

    public function deliveryReference(): ?string
    {
        return $this->messageId;
    }

    public function validateSettings(array $settings): bool
    {
        return ! empty($settings['from_address'] ?? null);
    }

    /**
     * Whether the content was rendered as HTML. Notifications without a recorded format, such as those
     * queued before 2.4 or created by hand, are HTML when their content has tags.
     */
    protected function isHtml(Notification $notification): bool
    {
        $format = $notification->data[self::FORMAT_KEY] ?? null;

        if ($format !== null) {
            return $format === TemplateRenderingService::FORMAT_HTML;
        }

        return strip_tags((string) $notification->content) !== (string) $notification->content;
    }

    protected function normalizeMessageId(?string $messageId): ?string
    {
        $messageId = trim((string) $messageId, " \t\n\r\0\x0B<>");

        return $messageId !== '' ? $messageId : null;
    }
}
