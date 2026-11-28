<?php

namespace Usamamuneerchaudhary\Notifier\Commands;

use Illuminate\Console\Command;
use Usamamuneerchaudhary\Notifier\Enums\NotificationStatus;
use Usamamuneerchaudhary\Notifier\Models\Notification;

class PruneNotificationsCommand extends Command
{
    protected $signature = 'notifier:prune
                            {--days= : Delete notifications created more than this many days ago (defaults to notifier.prune.after_days)}
                            {--dry-run : Count what would be deleted without deleting anything}';

    protected $description = 'Delete old notification records. Pending and sending notifications are always kept.';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('notifier.prune.after_days');

        if (! is_numeric($days) || (int) $days < 1) {
            $this->error('Pass --days or set notifier.prune.after_days to a whole number of days (1 or more).');

            return Command::FAILURE;
        }

        $cutoff = now()->subDays((int) $days);

        $query = Notification::query()
            ->where('created_at', '<', $cutoff)
            ->whereNotIn('status', [NotificationStatus::Pending->value, NotificationStatus::Sending->value]);

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("Would delete {$count} notification(s) created before {$cutoff->toDateTimeString()}.");

            return Command::SUCCESS;
        }

        $deleted = 0;

        $query->select('id')->chunkById(1000, function ($notifications) use (&$deleted): void {
            $deleted += Notification::whereKey($notifications->modelKeys())->delete();
        });

        $this->info("Deleted {$deleted} notification(s) created before {$cutoff->toDateTimeString()}.");

        return Command::SUCCESS;
    }
}
