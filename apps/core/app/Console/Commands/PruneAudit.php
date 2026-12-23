<?php

namespace App\Console\Commands;

use App\Security\AccessAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final class PruneAudit extends Command
{
    private const LIMIT = 500;

    protected $signature = 'security:prune-audit
        {--dry-run : Show eligible counts and backlog without deleting any entries}';

    protected $description = 'Apply an explicitly approved retention period to access and mutation audits.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $days = config('access_audit.retention_days');
        if ((! is_string($days) && ! is_int($days)) || ! preg_match('/\A[1-9][0-9]{0,3}\z/', (string) $days)
            || (! $dryRun && (! AccessAudit::enabled() || config('access_audit.prune_approved') !== true))) {
            $this->error('AUDIT_PRUNE_NOT_APPROVED');

            return self::FAILURE;
        }
        try {
            $hold = $this->held();
            $cutoff = now('UTC')->subDays((int) $days)->toDateTimeString();
            $result = DB::transaction(function () use ($dryRun, $cutoff, $hold): array {
                $result = [];
                foreach (['mutation_audit', 'access_audit'] as $name) {
                    $expired = DB::table($name)->where('created_at', '<', $cutoff)->whereNotIn('id', $hold);
                    $ids = (clone $expired)->orderBy('created_at')->orderBy('id')->limit(self::LIMIT + 1)->pluck('id');
                    $result[$name] = $dryRun ? min($ids->count(), self::LIMIT)
                        : (clone $expired)->whereIn('id', $ids->take(self::LIMIT))->delete();
                    $result[$name.'_more'] = (int) ($ids->count() > self::LIMIT);
                }
                if (! $dryRun && $result['mutation_audit'] + $result['access_audit'] > 0) {
                    AccessAudit::pruned();
                }

                return $result;
            }, 3);
            $this->info(($dryRun ? 'AUDIT_DRY_RUN' : 'AUDIT_PRUNED').' cutoff_utc='.str_replace(' ', 'T', $cutoff).'Z'
                .' mutations='.$result['mutation_audit'].' access='.$result['access_audit']
                .' more='.max($result['mutation_audit_more'], $result['access_audit_more']));

            return self::SUCCESS;
        } catch (Throwable) {
            AccessAudit::unavailable();
            $this->error('AUDIT_PRUNE_FAILED');

            return self::FAILURE;
        }
    }

    /** @return list<string> An invalid incident hold stops the entire run. */
    private function held(): array
    {
        $ids = config('access_audit.hold_ids');
        $until = config('access_audit.hold_until');
        if ($ids === '' && ($until === null || $until === '')) {
            return [];
        }
        if (! is_string($ids) || strlen($ids) > 3700 || (! is_string($until) && ! is_int($until))
            || ! preg_match('/\A[1-9][0-9]{9}\z/', (string) $until)) {
            throw new InvalidArgumentException;
        }
        $list = explode(',', $ids);
        foreach ($list as $id) {
            if (! Str::isUuid($id) || strtolower($id) !== $id) {
                throw new InvalidArgumentException;
            }
        }

        return now('UTC')->timestamp < (int) $until ? $list : [];
    }
}
