<?php

namespace Usamamuneerchaudhary\Notifier\Services;

use Illuminate\Support\Facades\Cache;
use Usamamuneerchaudhary\Notifier\Models\Notification;

class NotificationRepository
{
    /**
     * Get notification by tracking token (cache first, then the indexed column).
     * Returns null without a lookup for tokens longer than the column. The endpoint is public.
     */
    public function findByToken(string $token): ?Notification
    {
        if ($token === '' || strlen($token) > 64) {
            return null;
        }

        $notificationId = Cache::get("notifier:tracking_token:{$token}");

        if ($notificationId) {
            $notification = Notification::find($notificationId);

            if ($notification) {
                return $notification;
            }
        }

        $notification = Notification::where('tracking_token', $token)->first();

        if ($notification) {
            Cache::put("notifier:tracking_token:{$token}", $notification->id, now()->addDays(30));
        }

        return $notification;
    }

    /**
     * Get notification by the provider's message id (used by delivery webhooks).
     */
    public function findByProviderMessageId(string $messageId): ?Notification
    {
        return Notification::where('provider_message_id', $messageId)->latest('id')->first();
    }
}
