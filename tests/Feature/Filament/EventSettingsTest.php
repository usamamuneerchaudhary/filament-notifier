<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature\Filament;

use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Usamamuneerchaudhary\Notifier\Filament\Pages\EventChannelConfiguration;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages\CreateNotificationEvent;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages\EditNotificationEvent;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;
use Usamamuneerchaudhary\Notifier\Services\PreferenceService;
use Usamamuneerchaudhary\Notifier\Tests\FilamentTestCase;

class EventSettingsTest extends FilamentTestCase
{
    public function test_renaming_an_event_keeps_its_settings(): void
    {
        $event = $this->makeEvent('order.shipped', [
            'channels' => ['email', 'sms'],
            'fallbacks' => ['email' => 'sms'],
            'template' => 'shipped',
            'meta' => ['owner' => 'ops'],
        ]);

        Livewire::test(EditNotificationEvent::class, ['record' => $event->getRouteKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $event->refresh();

        $this->assertSame('Renamed', $event->name);
        $this->assertSame(['email', 'sms'], $event->settings['channels']);
        $this->assertSame('sms', $event->fallbackChannelFor('email'));
        $this->assertSame('shipped', $event->settings['template']);
        $this->assertSame(['owner' => 'ops'], $event->settings['meta']);
    }

    public function test_comma_separated_channels_are_stored_as_a_list(): void
    {
        Livewire::test(CreateNotificationEvent::class)
            ->fillForm([
                'group' => 'Orders',
                'name' => 'Order shipped',
                'key' => 'order.shipped',
                'settings' => ['channels' => 'email, sms'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['email', 'sms'], NotificationEvent::firstOrFail()->settings['channels']);
    }

    public function test_the_event_channels_page_reads_comma_separated_channels(): void
    {
        $this->makeChannel('email');
        $this->makeChannel('sms');
        $this->makeChannel('slack');
        $event = $this->makeEvent('order.shipped', ['channels' => 'email, sms']);

        Livewire::test(EventChannelConfiguration::class)
            ->assertOk()
            ->assertSet("data.event_{$event->id}.email", true)
            ->assertSet("data.event_{$event->id}.sms", true)
            ->assertSet("data.event_{$event->id}.slack", false)
            ->call('save');

        $this->assertSame(['email', 'sms'], $event->fresh()->settings['channels']);
    }

    public function test_the_event_channels_page_saves_a_ticked_channel(): void
    {
        $this->makeChannel('email');
        $this->makeChannel('sms');
        $event = $this->makeEvent('order.shipped', ['channels' => ['email'], 'template' => 'shipped']);

        Livewire::test(EventChannelConfiguration::class)
            ->set("data.event_{$event->id}.sms", true)
            ->call('save');

        $this->assertEqualsCanonicalizing(['email', 'sms'], $event->fresh()->settings['channels']);
        $this->assertSame('shipped', $event->fresh()->settings['template']);
    }

    public function test_the_event_channels_page_keeps_the_channels_when_nothing_changed(): void
    {
        $this->makeChannel('email');
        $event = $this->makeEvent('order.shipped', ['channels' => ['email']]);

        Livewire::test(EventChannelConfiguration::class)->call('save');

        $this->assertSame(['email'], $event->fresh()->settings['channels']);
    }

    public function test_the_event_channels_page_keeps_a_channel_that_is_switched_off(): void
    {
        $this->makeChannel('email');
        $this->makeChannel('sms', active: false);
        $event = $this->makeEvent('order.shipped', ['channels' => ['email', 'sms']]);

        Livewire::test(EventChannelConfiguration::class)->call('save');

        $this->assertEqualsCanonicalizing(['email', 'sms'], $event->fresh()->settings['channels']);
    }

    public function test_the_event_channels_page_is_hidden_until_there_is_an_active_event_and_channel(): void
    {
        $this->assertEventChannelsPageIsHidden();

        $channel = $this->makeChannel('email');
        $this->assertEventChannelsPageIsHidden();

        $event = $this->makeEvent();
        $this->assertTrue(EventChannelConfiguration::shouldRegisterNavigation());
        Livewire::test(EventChannelConfiguration::class)->assertOk();

        $channel->update(['is_active' => false]);
        $this->assertEventChannelsPageIsHidden();

        $channel->update(['is_active' => true]);
        $event->update(['is_active' => false]);
        $this->assertEventChannelsPageIsHidden();
    }

    public function test_the_panel_menu_works_before_the_migrations_have_run(): void
    {
        Schema::drop('notifier_channels');

        $this->assertFalse(EventChannelConfiguration::shouldRegisterNavigation());
    }

    public function test_preferences_default_to_comma_separated_channels(): void
    {
        $this->makeEvent('order.shipped', ['channels' => 'slack, sms']);

        $preferences = app(PreferenceService::class)->getUserPreferences($this->makeUser(), 'order.shipped');

        $this->assertSame(['email' => true, 'slack' => true, 'sms' => true], $preferences);
    }

    private function assertEventChannelsPageIsHidden(): void
    {
        $this->assertFalse(EventChannelConfiguration::shouldRegisterNavigation());
        Livewire::test(EventChannelConfiguration::class)->assertNotFound();
    }
}
