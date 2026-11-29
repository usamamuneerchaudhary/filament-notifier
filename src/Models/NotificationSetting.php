<?php

namespace Usamamuneerchaudhary\Notifier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class NotificationSetting extends Model
{
    protected $table = 'notifier_settings';

    protected $fillable = [
        'key',
        'value',
        'group',
    ];

    protected $casts = [
        'value' => 'json',
    ];

    protected static function booted(): void
    {
        $forget = function (self $setting): void {
            Cache::forget(static::cacheKey((string) $setting->key));

            if ($setting->isDirty('key') || $setting->wasChanged('key')) {
                Cache::forget(static::cacheKey((string) $setting->getOriginal('key')));
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * Read a setting. Lookups are cached for `notifier.cache.settings_ttl` seconds (0 disables
     * the cache) and forgotten whenever a setting is saved or deleted through the model.
     */
    public static function get(string $key, $default = null)
    {
        $ttl = (int) config('notifier.cache.settings_ttl', 300);

        $lookup = function () use ($key): array {
            $setting = static::where('key', $key)->first();

            return ['exists' => $setting !== null, 'value' => $setting?->value];
        };

        $stored = $ttl > 0 ? Cache::remember(static::cacheKey($key), $ttl, $lookup) : $lookup();

        return $stored['exists'] ? $stored['value'] : $default;
    }

    public static function cacheKey(string $key): string
    {
        return "notifier:setting:{$key}";
    }

    public static function set(string $key, $value, string $group = 'general'): void
    {
        static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'group' => $group,
            ]
        );
    }

    /**
     * Get all preference settings
     */
    public static function getPreferences(): array
    {
        $preferences = static::get('preferences', config('notifier.settings.preferences', []));

        return is_array($preferences) ? $preferences : [];
    }

    /**
     * Get all analytics settings
     */
    public static function getAnalytics(): array
    {
        $analytics = static::get('analytics', config('notifier.settings.analytics', []));

        return is_array($analytics) ? $analytics : [];
    }

    /**
     * Get all rate limiting settings
     */
    public static function getRateLimiting(): array
    {
        $rateLimiting = static::get('rate_limiting', config('notifier.settings.rate_limiting', []));

        return is_array($rateLimiting) ? $rateLimiting : [];
    }
}
