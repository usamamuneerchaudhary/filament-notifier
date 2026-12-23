<?php

namespace Usamamuneerchaudhary\Notifier\Filament\Concerns;

use Usamamuneerchaudhary\Notifier\FilamentNotifierPlugin;

/**
 * Applies the plugin's authorize() condition to an admin page or resource, on top of its own access rules.
 */
trait AuthorizesNotifierAccess
{
    /**
     * Whether the signed-in user may open this page or resource. Filament checks it on every request
     * and hides the navigation item when it is false.
     */
    public static function canAccess(): bool
    {
        return FilamentNotifierPlugin::allowsCurrentUser() && parent::canAccess();
    }
}
