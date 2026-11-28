<?php

namespace Usamamuneerchaudhary\Notifier\Tests\Feature;

use Usamamuneerchaudhary\Notifier\Models\Notification;
use Usamamuneerchaudhary\Notifier\Tests\TestCase;

class PruneNotificationsCommandTest extends TestCase
{
    public function test_it_deletes_old_finished_notifications_and_keeps_pending_ones(): void
    {
        $oldSent = $this->notification('sent', now()->subDays(40));
        $oldFailed = $this->notification('failed', now()->subDays(40));
        $oldPending = $this->notification('pending', now()->subDays(40));
        $recent = $this->notification('sent', now()->subDays(5));

        $this->artisan('notifier:prune', ['--days' => 30])->assertSuccessful();

        $this->assertModelMissing($oldSent);
        $this->assertModelMissing($oldFailed);
        $this->assertModelExists($oldPending);
        $this->assertModelExists($recent);
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $old = $this->notification('sent', now()->subDays(40));

        $this->artisan('notifier:prune', ['--days' => 30, '--dry-run' => true])
            ->expectsOutputToContain('Would delete 1 notification(s)')
            ->assertSuccessful();

        $this->assertModelExists($old);
    }

    public function test_it_reads_the_retention_from_config(): void
    {
        config()->set('notifier.prune.after_days', 30);
        $old = $this->notification('sent', now()->subDays(40));

        $this->artisan('notifier:prune')->assertSuccessful();

        $this->assertModelMissing($old);
    }

    public function test_it_refuses_to_run_without_a_retention(): void
    {
        $this->artisan('notifier:prune')->assertFailed();
    }

    private function notification(string $status, \DateTimeInterface $createdAt): Notification
    {
        $notification = Notification::create([
            'notification_template_id' => 1,
            'user_id' => 1,
            'channel' => 'email',
            'subject' => 'Subject',
            'content' => 'Content',
            'status' => $status,
        ]);

        $notification->forceFill(['created_at' => $createdAt])->save();

        return $notification;
    }
}
