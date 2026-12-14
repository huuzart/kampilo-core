<?php

namespace App\Console\Commands;

use App\Contacts\ContactInvitationDelivery;
use App\Domains\DomainVerification;
use App\Identity\Access\EmployeeInvitations;
use App\Identity\Invitations\InvitationService;
use App\Identity\WelcomeDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class WelcomeRun extends Command
{
    protected $signature = 'kampilo:welcome-run {--limit=10}';

    protected $description = 'Run bounded managed identity invitation and welcome deliveries';

    public function handle(WelcomeDelivery $delivery, DomainVerification $domains, EmployeeInvitations $employees, ContactInvitationDelivery $contacts, InvitationService $invitations): int
    {
        $started = microtime(true);
        $limit = (int) $this->option('limit');
        abort_unless($limit >= 1 && $limit <= 10, 422);
        $queues = [
            ['table' => 'employee_invitation_deliveries', 'service' => $employees],
            ['table' => 'identity_welcome_deliveries', 'service' => $delivery],
            ['table' => 'contact_invitation_deliveries', 'service' => $contacts],
            ['table' => 'identity_invitation_deliveries', 'service' => $invitations],
        ];
        $processed = 0;
        $transports = [];
        while ($processed < $limit && microtime(true) - $started < 15 && $queues !== []) {
            // A limit-one cron rotates queues instead of starving Contact invitations behind older identity work.
            foreach ($queues as &$queue) {
                $queue['attempted'] = DB::table($queue['table'])->max('attempted_at');
            }
            unset($queue);
            usort($queues, fn ($a, $b) => ($a['attempted'] ?? '') <=> ($b['attempted'] ?? ''));
            $progress = false;
            foreach ($queues as $index => $queue) {
                if ($processed >= $limit || microtime(true) - $started >= 15) {
                    break;
                }
                if (! DB::table($queue['table'])->where('status', 'queued')->orWhere(fn ($q) => $q->where('status', 'processing')->where('lease_until', '<=', now()))->exists()) {
                    unset($queues[$index]);

                    continue;
                }
                $batch = $queue['service']->run(1);
                if ($batch['processed'] === 0) {
                    unset($queues[$index]);

                    continue;
                }
                $progress = true;
                $processed += $batch['processed'];
                $transports[] = $batch['transport'];
            }
            if (! $progress) {
                break;
            }
        }
        $uniqueTransports = array_values(array_unique($transports));
        $transport = count($uniqueTransports) === 1
            ? $uniqueTransports[0]
            : ($uniqueTransports === []
                ? (app()->environment(['local', 'testing']) ? 'local_fake_only' : 'control_managed_welcome')
                : 'mixed_managed_identity');
        if (microtime(true) - $started < 15) {
            $domains->runOne();
        }
        $this->line(json_encode(['processed' => $processed, 'transport' => $transport], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
