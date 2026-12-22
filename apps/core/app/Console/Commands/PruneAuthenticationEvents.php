<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class PruneAuthenticationEvents extends Command
{
    public const RETENTION_DAYS = 30;

    private const BATCH_SIZE = 250;

    private const MAX_BATCHES = 4;

    protected $signature = 'security:prune-authentication-events
        {--dry-run : Count eligible rows up to the per-run limit without deleting them}';

    protected $description = 'Remove expired authentication events in bounded batches using the last attempt in UTC.';

    public function handle(): int
    {
        try {
            if (! Schema::hasTable('authentication_events')) {
                $this->info('AUTHENTICATION_EVENTS_SKIPPED table_missing');

                return self::SUCCESS;
            }

            $cutoff = now('UTC')->subDays(self::RETENTION_DAYS)->toDateTimeString();
            $expired = DB::table('authentication_events')->where('last_at', '<', $cutoff);
            $oldest = (clone $expired)->orderBy('last_at')->orderBy('id');

            if ($this->option('dry-run')) {
                $limit = self::BATCH_SIZE * self::MAX_BATCHES;
                $count = $oldest->limit($limit + 1)->pluck('id')->count();
                $this->info('AUTHENTICATION_EVENTS_DRY_RUN eligible='.min($count, $limit).' more='.(int) ($count > $limit));

                return self::SUCCESS;
            }

            $deleted = 0;
            for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
                $ids = (clone $oldest)->limit(self::BATCH_SIZE)->pluck('id');
                if ($ids->isEmpty()) {
                    break;
                }

                // A throttled bucket may have received a new attempt since selection.
                $deleted += (clone $expired)->whereIn('id', $ids)->delete();
                if ($ids->count() < self::BATCH_SIZE) {
                    break;
                }
            }

            $this->info('AUTHENTICATION_EVENTS_PRUNED deleted='.$deleted.' more='.(int) $expired->exists());

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('AUTHENTICATION_EVENTS_PRUNE_FAILED');

            return self::FAILURE;
        }
    }
}
