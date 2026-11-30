<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/** Keeps the notifications table small: read ones go after 90 days, everything after 180. Daily. */
class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete old notifications (read: 90 days, all: 180 days)';

    public function handle(): int
    {
        $read = DatabaseNotification::whereNotNull('read_at')->where('created_at', '<', now()->subDays(90))->delete();
        $old = DatabaseNotification::where('created_at', '<', now()->subDays(180))->delete();

        $this->info(($read + $old).' old notification(s) deleted.');

        return self::SUCCESS;
    }
}
