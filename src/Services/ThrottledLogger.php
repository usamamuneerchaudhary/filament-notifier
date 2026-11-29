<?php

namespace Usamamuneerchaudhary\Notifier\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Logs a repeating message once per window instead of once per recipient.
 */
class ThrottledLogger
{
    /**
     * @param  string  $key  what makes two occurrences "the same", e.g. "rate-limit:global:daily"
     */
    public static function log(string $level, string $key, string $message, array $context = []): void
    {
        $seconds = (int) config('notifier.logging.throttle', 300);

        if ($seconds <= 0) {
            Log::log($level, $message, $context);

            return;
        }

        $windowKey = 'notifier:log:'.sha1($key);
        $suppressedKey = $windowKey.':suppressed';

        try {
            if (! Cache::add($windowKey, true, $seconds)) {
                // Already logged in this window: count it so the next line can say so.
                Cache::add($suppressedKey, 0, $seconds * 2);
                Cache::increment($suppressedKey);

                return;
            }

            $suppressed = (int) Cache::pull($suppressedKey, 0);
        } catch (Throwable) {
            // No working cache: log rather than risk losing the line.
            $suppressed = 0;
        }

        if ($suppressed > 0) {
            $context['suppressed_since_last_log'] = $suppressed;
        }

        Log::log($level, $message, $context);
    }
}
