<?php

namespace Usamamuneerchaudhary\Notifier;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Usamamuneerchaudhary\Notifier\Filament\Pages\EventChannelConfiguration;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotificationPreferences;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotificationSettings;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotifierDashboard;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationChannelResource;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationResource;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationTemplateResource;

class FilamentNotifierPlugin implements Plugin
{
    protected bool|Closure $hasPreferencesPage = true;

    protected bool|Closure $authorization = true;

    public function getId(): string
    {
        return 'notifier';
    }

    /**
     * Show or hide the self-service "Notification Preferences" page for panel users.
     */
    public function preferencesPage(bool|Closure $condition = true): static
    {
        $this->hasPreferencesPage = $condition;

        return $this;
    }

    public function hasPreferencesPage(): bool
    {
        return (bool) value($this->hasPreferencesPage);
    }

    /**
     * Limit the dashboard, settings, channels, events, templates and notifications to some panel users.
     * A closure receives the signed-in user. The "Notification Preferences" page stays open to everyone.
     */
    public function authorize(bool|Closure $condition = true): static
    {
        $this->authorization = $condition;

        return $this;
    }

    /**
     * Whether the signed-in user passes the authorize() condition of the current panel.
     * Returns true when the panel does not use this plugin, so each class falls back to its own rules.
     */
    public static function allowsCurrentUser(): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if (! $panel?->hasPlugin('notifier')) {
            return true;
        }

        $plugin = $panel->getPlugin('notifier');

        return ! $plugin instanceof self || (bool) value($plugin->authorization, Filament::auth()->user());
    }

    public function register(Panel $panel): void
    {
        $pages = [
            NotifierDashboard::class,
            NotificationSettings::class,
            EventChannelConfiguration::class,
        ];

        if ($this->hasPreferencesPage()) {
            $pages[] = NotificationPreferences::class;
        }

        $panel
            ->resources([
                NotificationChannelResource::class,
                NotificationEventResource::class,
                NotificationTemplateResource::class,
                NotificationResource::class,
            ])
            ->pages($pages);
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public static function make(): static
    {
        return new static;
    }
}
