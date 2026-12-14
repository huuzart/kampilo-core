<?php

namespace App\Console\Commands;

use App\Identity\Invitations\InvitationService;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class InvitationsRun extends Command
{
    protected $signature = 'kampilo:invitations:run {--limit=10 : Maximum ten managed invitation deliveries}';

    protected $description = 'Run bounded managed organisation invitation deliveries';

    public function handle(InvitationService $invitations): int
    {
        $limit = $this->option('limit');
        if (! is_string($limit) || ! ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 10) {
            $this->line('{"status":"blocked","code":"invalid_batch_limit"}');

            return self::FAILURE;
        }
        try {
            $this->line(json_encode($invitations->run((int) $limit), JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (HttpException) {
            $this->line('{"status":"blocked","code":"invitation_transport_required"}');

            return self::FAILURE;
        }
    }
}
