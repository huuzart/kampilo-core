<?php

namespace App\Console\Commands;

use App\Mail\AuthenticationSpike;
use App\Mail\StrictSmtpProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Runs outside HTTP. A single shared reservation bounds mail even for concurrent scheduler invocations. */
final class CheckAuthentication extends Command
{
    protected $signature = 'security:check-authentication';
    protected $description = 'Meld een piek aan mislukte of geblokkeerde aanmeldpogingen aan de installatiebeheerder.';

    private const MAILER = 'kampilo_security_alert';
    private const COOLDOWN = 'security:authentication-spike:reserved';
    private const STAGES = ['login', 'mfa', 'privileged_mfa', 'reset'];

    /** Catch a window that reached the threshold between two one-minute scheduler ticks. */
    private function recentPeak(Builder $events, CarbonInterface $now, int $threshold): ?CarbonInterface
    {
        // At most 360 timestamp groups. Each throttled bucket covers one second only.
        $seconds = (clone $events)->where('last_at', '>', $now->copy()->subMinutes(6))
            ->where('last_at', '<=', $now)->select('last_at')->selectRaw('SUM(attempts) AS amount')
            ->groupBy('last_at')->orderBy('last_at')->get();
        $queue = new \SplQueue();
        $total = 0;
        $peak = null;
        $since = $now->getTimestamp() - 60;
        foreach ($seconds as $second) {
            $time = CarbonImmutable::parse($second->last_at, 'UTC');
            $stamp = $time->getTimestamp();
            while (! $queue->isEmpty() && $queue->bottom()[0] <= $stamp - 300) {
                $total -= $queue->dequeue()[1];
            }
            $total += (int) $second->amount;
            $queue->enqueue([$stamp, (int) $second->amount]);
            if ($stamp > $since && $total >= $threshold) {
                $peak = $time;
            }
        }

        return $peak;
    }

    public function handle(StrictSmtpProfile $smtp): int
    {
        if (PHP_SAPI !== 'cli' || ! app()->runningInConsole()) {
            return self::FAILURE;
        }
        $recipient = config('security_alerts.recipient');
        if ($recipient === null || $recipient === '') {
            $this->info('AUTHENTICATION_ALERT_DISABLED');

            return self::SUCCESS;
        }
        $threshold = config('security_alerts.threshold');
        if (! is_string($recipient) || strlen($recipient) > 254 || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || ! is_int($threshold) || $threshold < 1 || $threshold > 100000) {
            $this->error('AUTHENTICATION_ALERT_CONFIGURATION_INVALID');

            return self::FAILURE;
        }

        try {
            $testing = app()->environment('testing') && config('mail.default') === 'array';
            if (! $testing && ! in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database', 'redis'], true)) {
                throw new \RuntimeException('SHARED_ALERT_CACHE_REQUIRED');
            }
            $profile = $testing ? null : $smtp->validate(config('mail.mailers.'.self::MAILER), self::MAILER);
            $now = now('UTC')->startOfSecond();
            $events = DB::table('authentication_events')
                ->whereIn('stage', self::STAGES)->whereIn('outcome', ['failed', 'throttled']);
            $start = $now->copy()->subMinutes(5);
            $count = (int) (clone $events)->where('last_at', '>', $start)->where('last_at', '<=', $now)->sum('attempts');
            if ($count === 0) {
                return self::SUCCESS;
            }
            $end = $count >= $threshold ? $now : $this->recentPeak($events, $now, $threshold);
            if ($end === null) {
                return self::SUCCESS;
            }
            $start = $end->copy()->subMinutes(5);
            $summary = $events->where('last_at', '>', $start)->where('last_at', '<=', $end)
                ->selectRaw("SUM(attempts) AS attempts_total, SUM(CASE WHEN outcome = 'failed' THEN attempts ELSE 0 END) AS failures")
                ->selectRaw('COUNT(DISTINCT source_tag) AS source_count, COUNT(DISTINCT account_tag) AS target_count')
                ->first();
            $attempts = (int) $summary->attempts_total;
            if ($attempts < $threshold) {
                return self::SUCCESS;
            }

            // Reserve before SMTP. A network timeout can occur after acceptance by the server.
            if (! Cache::add(self::COOLDOWN, true, 30 * 60)) {
                $this->info('AUTHENTICATION_ALERT_SUPPRESSED');

                return self::SUCCESS;
            }
            $failed = (int) $summary->failures;
            $message = new AuthenticationSpike(
                $attempts, $failed, $attempts - $failed, (int) $summary->source_count, (int) $summary->target_count,
                $start->toDateTimeString(), $end->toDateTimeString(),
            );
            if ($profile === null) {
                Mail::to($recipient)->send($message);
            } else {
                // Isolate operator mail from tenant mail settings and framework recipient overrides.
                $mailer = new Mailer(self::MAILER, app('view'), $smtp->transport($profile));
                $message->from($profile['from_address'], $profile['from_name']);
                if ($mailer->to($recipient)->send($message) === null) {
                    throw new \RuntimeException('ALERT_DELIVERY_UNCONFIRMED');
                }
            }
            $this->info('AUTHENTICATION_ALERT_SENT');

            return self::SUCCESS;
        } catch (Throwable) {
            // Do not leak credentials, addresses, transport replies or SQL to scheduler output.
            $this->error('AUTHENTICATION_ALERT_FAILED');

            return self::FAILURE;
        }
    }
}
