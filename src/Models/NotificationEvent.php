<?php

namespace Usamamuneerchaudhary\Notifier\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class NotificationEvent extends Model
{
    protected $table = 'notifier_events';

    protected $fillable = [
        'group',
        'name',
        'key',
        'description',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            // Check if settings column exists before trying to save
            try {
                $columns = Schema::getColumnListing($model->getTable());
                if (! in_array('settings', $columns)) {
                    // Remove settings from attributes if no column
                    unset($model->attributes['settings']);
                    unset($model->original['settings']);
                } elseif (empty($model->settings) || $model->settings === []) {

                    $model->settings = null;
                }
            } catch (\Exception $e) {
                // If we cant check, just unset it to be safe
                unset($model->attributes['settings']);
            }
        });
    }

    /**
     * Channel types configured for this event. Accepts an array or a comma separated string
     * (the settings key/value editor stores strings).
     *
     * @return array<int, string>
     */
    public function channelList(): array
    {
        return self::parseChannels($this->settings['channels'] ?? null);
    }

    /**
     * Channel types from an array or a comma separated string. Anything else is an empty list.
     *
     * @return array<int, string>
     */
    protected static function parseChannels(mixed $channels): array
    {
        if (is_string($channels)) {
            $channels = explode(',', $channels);
        }

        if (! is_array($channels)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($channel): string => trim((string) $channel),
            $channels
        )));
    }

    /**
     * Settings as flat pairs for the key/value editor, which drops everything when a value is an array.
     * Channels become a comma separated string and fallbacks become `fallback.{channel}` pairs.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array<string, mixed>
     */
    public static function settingsToFormState(?array $settings): array
    {
        $state = [];

        foreach ($settings ?? [] as $key => $value) {
            if ($key === 'channels' && is_array($value) && array_is_list($value)) {
                $state[$key] = implode(', ', $value);
            } elseif ($key === 'fallbacks' && is_array($value)) {
                foreach ($value as $channel => $fallback) {
                    $state["fallback.{$channel}"] = $fallback;
                }
            } else {
                $state[$key] = is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $value;
            }
        }

        return $state;
    }

    /**
     * Turn key/value editor pairs back into settings: channels as a list, JSON arrays and objects as arrays.
     *
     * @param  array<string, mixed>|null  $state
     * @return array<string, mixed>
     */
    public static function settingsFromFormState(?array $state): array
    {
        $settings = [];

        foreach ($state ?? [] as $key => $value) {
            if ($key === 'channels') {
                $value = self::parseChannels($value);
            } elseif (is_string($value) && preg_match('/^\s*[\[{]/', $value) === 1) {
                $decoded = json_decode($value, true);
                $value = is_array($decoded) ? $decoded : $value;
            }

            $settings[$key] = $value;
        }

        return $settings;
    }

    /**
     * Channel to fall back to when delivery on $channel permanently fails.
     *
     * Configure with `fallbacks => ['email' => 'sms']` or the key/value setting `fallback.email = sms`.
     */
    public function fallbackChannelFor(string $channel): ?string
    {
        $settings = $this->settings ?? [];
        $fallback = $settings['fallbacks'][$channel] ?? $settings["fallback.{$channel}"] ?? null;

        if (! is_string($fallback)) {
            return null;
        }

        $fallback = trim($fallback);

        return $fallback !== '' && $fallback !== $channel ? $fallback : null;
    }

    public function templates(): HasMany
    {
        return $this->hasMany(NotificationTemplate::class, 'event_key', 'key');
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }
}
