<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature\Filament;

use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Usamamuneerchaudhary\Notifier\Filament\Pages\EventChannelConfiguration;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotificationPreferences;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotificationSettings;
use Usamamuneerchaudhary\Notifier\Filament\Pages\NotifierDashboard;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationChannelResource\Pages\ListNotificationChannels;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages\ListNotificationEvents;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationResource\Pages\ListNotifications;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationTemplateResource\Pages\ListNotificationTemplates;
use Usamamuneerchaudhary\Notifier\Models\NotificationSetting;
use Usamamuneerchaudhary\Notifier\Tests\FilamentTestCase;
use Usamamuneerchaudhary\Notifier\Tests\Fixtures\User;

class PanelAccessTest extends FilamentTestCase
{
    /**
     * @param  class-string  $page
     */
    #[DataProvider('adminPages')]
    public function test_an_admin_page_is_open_by_default_and_forbidden_when_not_authorized(string $page): void
    {
        $this->makeChannel('email');
        $this->makeEvent();

        Livewire::test($page)->assertOk();

        Filament::getPlugin('notifier')->authorize(false);

        Livewire::test($page)->assertForbidden();
    }

    public function test_the_authorize_closure_receives_the_signed_in_user(): void
    {
        Filament::getPlugin('notifier')->authorize(fn (User $user): bool => $user->name === 'Admin');

        $this->assertFalse(NotificationSettings::canAccess());

        $this->actingAs($this->makeUser(['name' => 'Admin']));

        $this->assertTrue(NotificationSettings::canAccess());
    }

    public function test_settings_cannot_be_saved_after_access_is_revoked(): void
    {
        $page = Livewire::test(NotificationSettings::class);

        Filament::getPlugin('notifier')->authorize(false);

        $page->call('save')->assertForbidden();
        $this->assertSame(0, NotificationSetting::count());
    }

    public function test_the_preferences_page_stays_open_to_every_panel_user(): void
    {
        Filament::getPlugin('notifier')->authorize(false);

        $this->assertTrue(NotificationPreferences::canAccess());
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function adminPages(): array
    {
        return [
            'dashboard' => [NotifierDashboard::class],
            'settings' => [NotificationSettings::class],
            'event channels' => [EventChannelConfiguration::class],
            'channels' => [ListNotificationChannels::class],
            'events' => [ListNotificationEvents::class],
            'templates' => [ListNotificationTemplates::class],
            'notifications' => [ListNotifications::class],
        ];
    }
}
