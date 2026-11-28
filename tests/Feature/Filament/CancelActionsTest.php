<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature\Filament;

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationResource\Pages\ListNotifications;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationResource\Pages\ViewNotification;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Tests\FilamentTestCase;

class CancelActionsTest extends FilamentTestCase
{
    public function test_the_table_cancels_a_pending_notification(): void
    {
        $pending = $this->notification('pending');

        Livewire::test(ListNotifications::class)
            ->callAction(TestAction::make('cancel')->table($pending));

        $this->assertSame(NotificationStatus::Cancelled->value, $pending->fresh()->status);
    }

    public function test_the_cancel_action_is_hidden_once_a_notification_is_sent(): void
    {
        $sent = $this->notification('sent');

        Livewire::test(ListNotifications::class)
            ->assertActionHidden(TestAction::make('cancel')->table($sent));
    }

    public function test_the_bulk_action_cancels_only_pending_notifications(): void
    {
        $pending = $this->notification('pending');
        $sent = $this->notification('sent');

        Livewire::test(ListNotifications::class)
            ->selectTableRecords([$pending, $sent])
            ->callAction(TestAction::make('cancelPending')->table()->bulk());

        $this->assertSame(NotificationStatus::Cancelled->value, $pending->fresh()->status);
        $this->assertSame(NotificationStatus::Sent->value, $sent->fresh()->status);
    }

    public function test_the_view_page_cancels_a_pending_notification(): void
    {
        $pending = $this->notification('pending');

        Livewire::test(ViewNotification::class, ['record' => $pending->getRouteKey()])
            ->callAction('cancel');

        $this->assertSame(NotificationStatus::Cancelled->value, $pending->fresh()->status);
    }

    private function notification(string $status): Notification
    {
        $event = $this->makeEvent('order.'.uniqid());

        return Notification::create([
            'notification_template_id' => $this->makeTemplate($event)->id,
            'user_id' => auth()->id(),
            'channel' => 'email',
            'event_key' => $event->key,
            'subject' => 'Subject',
            'content' => 'Content',
            'status' => $status,
            'scheduled_at' => now()->addDay(),
        ]);
    }
}
