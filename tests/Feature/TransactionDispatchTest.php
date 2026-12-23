<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Facades\Notifier;
use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Tests\Fixtures\RecordingDriver;
use Usamamuneerchaudhary\Notifier\Tests\UserTestCase;

class TransactionDispatchTest extends UserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingDriver::$sent = [];
        config(['queue.default' => 'sync']);
        Notifier::extend('pager', RecordingDriver::class);
        $this->makeChannel('pager');
        $this->makeTemplate($this->makeEvent('order.shipped', ['channels' => ['pager']]));
    }

    public function test_a_notification_is_delivered_only_after_the_transaction_commits(): void
    {
        $user = $this->makeUser();

        $sentInsideTransaction = DB::transaction(function () use ($user): array {
            Notifier::send($user, 'order.shipped');

            return RecordingDriver::$sent;
        });

        $this->assertSame([], $sentInsideTransaction);
        $this->assertCount(1, RecordingDriver::$sent);
        $this->assertSame(NotificationStatus::Sent->value, Notification::firstOrFail()->status);
    }

    public function test_nothing_is_delivered_when_the_transaction_rolls_back(): void
    {
        $user = $this->makeUser();

        try {
            DB::transaction(function () use ($user): void {
                Notifier::send($user, 'order.shipped');

                throw new RuntimeException('Order failed.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], RecordingDriver::$sent);
        $this->assertSame(0, Notification::count());
    }
}
