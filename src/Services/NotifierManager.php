<?php

namespace Usamamuneerchaudhary\Notifier\Services;

use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Jobs\SendNotificationJob;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Models\NotificationChannel;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;
use Usamamuneerchaudhary\Notifier\Models\NotificationTemplate;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\ChannelDriverInterface;
use Usamamuneerchaudhary\Notifier\Services\ChannelDrivers\EmailDriver;

class NotifierManager
{
    protected array $channels = [];

    protected array $events = [];

    /** @var array<string, string> */
    protected array $channelLabels = [];

    /**
     * Register a channel driver: an instance, a class name, or a closure that returns one.
     * Registering a built-in type (email, sms, ...) replaces the package driver.
     */
    public function registerChannel(string $type, $handler, ?string $label = null): void
    {
        $this->channels[$type] = $handler;

        if ($label !== null && $label !== '') {
            $this->channelLabels[$type] = $label;
        }
    }

    /**
     * Fluent alias of registerChannel(), for service providers.
     *
     *     Notifier::extend('telegram', TelegramDriver::class, 'Telegram');
     *
     * @param  ChannelDriverInterface|Closure(): ChannelDriverInterface|class-string<ChannelDriverInterface>  $driver
     */
    public function extend(string $type, ChannelDriverInterface|Closure|string $driver, ?string $label = null): static
    {
        $this->registerChannel($type, $driver, $label);

        return $this;
    }

    /**
     * The registered driver for a channel type, or null when none was registered (or it is not a driver).
     * Every send gets its own driver: class names and closures are resolved again and registered
     * instances are cloned, so state such as a failure reason never carries over to the next send.
     */
    public function resolveDriver(string $type): ?ChannelDriverInterface
    {
        $handler = $this->channels[$type] ?? null;

        if ($handler instanceof ChannelDriverInterface) {
            return clone $handler;
        }

        if ($handler instanceof Closure) {
            $handler = $handler(app());
        } elseif (is_string($handler) && class_exists($handler)) {
            $handler = app($handler);
        }

        return $handler instanceof ChannelDriverInterface ? $handler : null;
    }

    /**
     * Labels for registered channel types that the package does not ship, keyed by type.
     *
     * @return array<string, string>
     */
    public function customChannelTypes(): array
    {
        $types = [];

        foreach (array_keys($this->channels) as $type) {
            if (isset(ChannelDriverFactory::TYPES[$type]) || ! $this->resolvesToDriver($type)) {
                continue;
            }

            $types[$type] = $this->channelLabels[$type] ?? Str::headline($type);
        }

        return $types;
    }

    protected function resolvesToDriver(string $type): bool
    {
        $handler = $this->channels[$type] ?? null;

        if ($handler instanceof ChannelDriverInterface) {
            return true;
        }

        return $handler instanceof Closure
            || (is_string($handler) && is_subclass_of($handler, ChannelDriverInterface::class));
    }

    public function registerEvent(string $key, array $config): void
    {
        $this->events[$key] = $config;
    }

    /**
     * The config an event was registered with in code, or null when it was not.
     *
     * @return array<string, mixed>|null
     */
    public function registeredEvent(string $key): ?array
    {
        return $this->events[$key] ?? null;
    }

    /**
     * Send the event to every channel configured for it, honouring the user's preferences.
     */
    public function send($user, string $eventKey, array $data = []): void
    {
        $this->deliverToChannels($user, $eventKey, $data);
    }

    /**
     * Same as send(), but delivers synchronously instead of queueing.
     */
    public function sendNow($user, string $eventKey, array $data = []): void
    {
        $this->deliverToChannels($user, $eventKey, $data, synchronous: true);
    }

    /**
     * Send the event through a single channel (still honouring the user's preferences).
     */
    public function sendToChannel($user, string $eventKey, string $channelType, array $data = []): void
    {
        try {
            $eventConfig = $this->getEventConfig($eventKey);
            if (! $eventConfig) {
                ThrottledLogger::log('warning', "missing-event:{$eventKey}", "Event configuration not found for: {$eventKey}");

                return;
            }

            $template = $this->getTemplate($eventConfig['template'] ?? null);
            if (! $template) {
                ThrottledLogger::log('warning', "missing-template:{$eventKey}", "Template not found for event: {$eventKey}");

                return;
            }

            $preferences = app(PreferenceService::class)->getUserPreferences($user, $eventKey);
            if (! app(PreferenceService::class)->shouldSendToChannel($user, $channelType, $preferences)) {
                ThrottledLogger::log('info', "channel-unavailable:{$eventKey}:{$channelType}", "Channel {$channelType} is not available, active or enabled for the user", [
                    'event_key' => $eventKey,
                    'channel' => $channelType,
                ]);

                return;
            }

            $this->createNotification($user, $template, $channelType, $data, $eventKey);
        } catch (\Exception $e) {
            Log::error("Failed to send notification to channel {$channelType} for event {$eventKey}: ".$e->getMessage());
        }
    }

    /**
     * Schedule the event for later. Each channel is queued once, delayed until $scheduledAt.
     */
    public function schedule($user, string $eventKey, Carbon $scheduledAt, array $data = []): void
    {
        $this->deliverToChannels($user, $eventKey, $data, scheduledAt: $scheduledAt);
    }

    /**
     * Cancel the user's scheduled notifications that have not gone out yet, optionally for one event.
     *
     * @return int The number of notifications cancelled
     */
    public function cancelScheduled($user, ?string $eventKey = null): int
    {
        $userId = is_object($user) ? ($user->id ?? null) : $user;

        if ($userId === null) {
            return 0;
        }

        return Notification::query()
            ->where('user_id', $userId)
            ->where('status', NotificationStatus::Pending->value)
            ->whereNotNull('scheduled_at')
            ->when($eventKey !== null, fn ($query) => $query->where('event_key', $eventKey))
            ->get()
            ->filter(fn (Notification $notification): bool => $notification->cancel('Cancelled before it was sent.'))
            ->count();
    }

    /**
     * Queue a failed notification again.
     */
    public function retryNotification(Notification $notification): void
    {
        $notification->update([
            'status' => NotificationStatus::Pending->value,
            'error' => null,
            'attempts' => 0,
            'next_retry_at' => null,
        ]);

        $this->dispatchJob($notification, false, null);
    }

    /**
     * Create and queue a notification on the event's fallback channel after a permanent failure.
     */
    public function dispatchFallback(Notification $failed): ?Notification
    {
        try {
            if ($failed->isFallback() || ! $failed->event_key) {
                return null;
            }

            if (Notification::where('fallback_for_notification_id', $failed->id)->exists()) {
                return null;
            }

            $fallbackChannel = $this->fallbackChannelFor($failed->event_key, $failed->channel);
            if (! $fallbackChannel) {
                return null;
            }

            $user = $failed->user;
            $template = $failed->template;
            if (! $user || ! $template) {
                return null;
            }

            $preferenceService = app(PreferenceService::class);
            $preferences = $preferenceService->getUserPreferences($user, $failed->event_key);
            if (! $preferenceService->shouldSendToChannel($user, $fallbackChannel, $preferences)) {
                return null;
            }

            $data = $failed->data ?? [];
            unset($data['tracking_token'], $data[EmailDriver::FORMAT_KEY]);

            return $this->createNotification($user, $template, $fallbackChannel, $data, $failed->event_key, fallbackFor: $failed->id);
        } catch (\Throwable $e) {
            Log::error("Failed to dispatch fallback for notification {$failed->id}: ".$e->getMessage());

            return null;
        }
    }

    protected function deliverToChannels($user, string $eventKey, array $data, bool $synchronous = false, ?Carbon $scheduledAt = null): void
    {
        try {
            $eventConfig = $this->getEventConfig($eventKey);
            if (! $eventConfig) {
                ThrottledLogger::log('warning', "missing-event:{$eventKey}", "Event configuration not found for: {$eventKey}");

                return;
            }

            $template = $this->getTemplate($eventConfig['template'] ?? null);
            if (! $template) {
                ThrottledLogger::log('warning', "missing-template:{$eventKey}", "Template not found for event: {$eventKey}");

                return;
            }

            $preferenceService = app(PreferenceService::class);
            $preferences = $preferenceService->getUserPreferences($user, $eventKey);

            foreach ($eventConfig['channels'] ?? [] as $channelType) {
                if (! $preferenceService->shouldSendToChannel($user, $channelType, $preferences)) {
                    continue;
                }

                $this->createNotification($user, $template, $channelType, $data, $eventKey, $synchronous, $scheduledAt);
            }
        } catch (\Exception $e) {
            Log::error("Failed to send notification for event {$eventKey}: ".$e->getMessage());
        }
    }

    /**
     * Events switched off in the admin never send, including events registered in code.
     */
    protected function getEventConfig(string $eventKey): ?array
    {
        $event = NotificationEvent::where('key', $eventKey)->first();

        if ($event && ! $event->is_active) {
            ThrottledLogger::log('info', "inactive-event:{$eventKey}", "Notification event {$eventKey} is inactive; nothing was sent.");

            return null;
        }

        if (isset($this->events[$eventKey])) {
            return $this->events[$eventKey];
        }

        if ($event) {
            $template = $event->templates()->where('is_active', true)->first();
            if ($template) {
                return [
                    'channels' => $event->channelList() ?: ['email'],
                    'template' => $template,
                ];
            }
        }

        return null;
    }

    protected function fallbackChannelFor(string $eventKey, string $channel): ?string
    {
        $configured = $this->events[$eventKey]['fallbacks'][$channel] ?? null;
        if (is_string($configured) && $configured !== '' && $configured !== $channel) {
            return $configured;
        }

        return NotificationEvent::where('key', $eventKey)->first()?->fallbackChannelFor($channel);
    }

    protected function getTemplate($template): ?NotificationTemplate
    {
        if (! $template) {
            return null;
        }

        if ($template instanceof NotificationTemplate) {
            return $template->is_active === false ? null : $template;
        }

        return NotificationTemplate::where('name', $template)->where('is_active', true)->first();
    }

    protected function createNotification(
        $user,
        NotificationTemplate $template,
        string $channelType,
        array $data,
        string $eventKey,
        bool $synchronous = false,
        ?Carbon $scheduledAt = null,
        ?int $fallbackFor = null,
    ): ?Notification {
        $rateLimitingService = app(RateLimitingService::class);
        $userId = $user->id ?? null;

        // Scheduled notifications take their rate-limit slot when they are sent, not when they are scheduled.
        $isScheduled = $scheduledAt !== null && $scheduledAt->isFuture();
        $retryAfter = $isScheduled ? null : $rateLimitingService->attempt($userId, $channelType);
        $isRateLimited = $retryAfter !== null;

        if ($isRateLimited && $rateLimitingService->mode() !== RateLimitingService::MODE_DEFER) {
            ThrottledLogger::log('warning', "rate-limited:{$eventKey}:{$channelType}", 'Notification creation blocked due to rate limit', [
                'user_id' => $userId,
                'event_key' => $eventKey,
                'channel' => $channelType,
            ]);

            return null;
        }

        // Generate tracking token for analytics
        $trackingToken = Str::random(32);

        $dataWithUser = array_merge($data, ['user' => $user, 'tracking_token' => $trackingToken]);

        if ($channelType === 'email' && ! isset($data['unsubscribe_url']) && $userId !== null) {
            $unsubscribeUrl = app(UnsubscribeService::class)->urlFor($user, $eventKey);
            if ($unsubscribeUrl) {
                $dataWithUser['unsubscribe_url'] = $unsubscribeUrl;
            }
        }

        $renderedContent = app(TemplateRenderingService::class)->render($template, $dataWithUser, $channelType);

        $format = $channelType === 'email' ? [EmailDriver::FORMAT_KEY => $renderedContent['format']] : [];

        $notification = Notification::create([
            'notification_template_id' => $template->id,
            'user_id' => $userId,
            'channel' => $channelType,
            'event_key' => $eventKey,
            'subject' => $renderedContent['subject'] ?? '',
            'content' => $renderedContent['content'] ?? '',
            'data' => array_merge($data, ['tracking_token' => $trackingToken], $format),
            'tracking_token' => $trackingToken,
            'scheduled_at' => $scheduledAt,
            'status' => NotificationStatus::Pending->value,
            'fallback_for_notification_id' => $fallbackFor,
        ]);

        Cache::put(
            "notifier:tracking_token:{$trackingToken}",
            $notification->id,
            now()->addDays(30)
        );

        $delay = $scheduledAt ? max(0, (int) now()->diffInSeconds($scheduledAt, false)) : 0;
        if ($isRateLimited) {
            $delay = max($delay, $retryAfter + random_int(0, 5));
        }

        $this->dispatchJob($notification, $isRateLimited || $isScheduled, $delay > 0 ? $delay : null, $synchronous && $delay === 0);

        return $notification;
    }

    protected function dispatchJob(Notification $notification, bool $respectRateLimit, ?int $delaySeconds, bool $synchronous = false): void
    {
        $job = new SendNotificationJob(
            $notification->id,
            $respectRateLimit,
            $delaySeconds !== null ? now()->addSeconds($delaySeconds)->getTimestamp() : null,
        );

        $job->afterCommit();

        $queue = config('notifier.defaults.queue');
        if (is_string($queue) && $queue !== '') {
            $job->onQueue($queue);
        }

        if ($synchronous) {
            try {
                SendNotificationJob::dispatchSync($notification->id);
            } catch (\Throwable $e) {
                (new SendNotificationJob($notification->id))->failed($e);
            }

            return;
        }

        $pending = dispatch($job);

        if ($delaySeconds !== null) {
            $pending->delay(now()->addSeconds($delaySeconds));
        }
    }

    /**
     * Registered channel types plus the channels that are active in the database.
     */
    public function getRegisteredChannels(): array
    {
        try {
            $active = NotificationChannel::where('is_active', true)->pluck('type')->all();
        } catch (\Throwable) {
            $active = [];
        }

        return array_values(array_unique(array_merge(array_keys($this->channels), $active)));
    }

    public function getRegisteredEvents(): array
    {
        return array_keys($this->events);
    }
}
