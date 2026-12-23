<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature\Filament;

use Livewire\Livewire;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages\CreateNotificationEvent;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages\EditNotificationEvent;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;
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
}
