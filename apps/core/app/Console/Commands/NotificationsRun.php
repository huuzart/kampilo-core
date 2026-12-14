<?php

namespace App\Console\Commands;

use App\Notifications\NotificationRunner;
use Illuminate\Console\Command;
use Throwable;

class NotificationsRun extends Command
{
    protected $signature = 'kampilo:notifications-run {--batch=20}';

    protected $description = 'Process a bounded, leased notification batch without exposing payloads or secrets.';

    public function handle(NotificationRunner $runner): int
    {
        try {
            $result = $runner->run((int) $this->option('batch'));
            $this->info($result['acquired'] ? 'NOTIFICATIONS_BATCH_COMPLETE events='.$result['events'].' deliveries='.$result['deliveries'] : 'NOTIFICATIONS_RUNNER_ALREADY_LEASED');

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('NOTIFICATIONS_BATCH_FAILED_CHECK_PRIVATE_STATUS');

            return self::FAILURE;
        }
    }
}
