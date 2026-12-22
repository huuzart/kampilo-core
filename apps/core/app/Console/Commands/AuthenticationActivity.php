<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Installation-wide report for operators with access to the private Artisan console. */
final class AuthenticationActivity extends Command
{
    protected $signature = 'security:authentication-report
        {--minutes=15 : Terugkijken in minuten, van 1 tot 1440}
        {--limit=50 : Aantal recente regels, van 1 tot 200}';

    protected $description = 'Bekijk aanmeldpogingen en signalen voor deze installatie via de beheerconsole.';

    private const STAGES = [
        'login' => 'Aanmelden',
        'mfa' => 'MFA',
        'privileged_mfa' => 'Extra MFA',
        'reset' => 'Wachtwoordherstel',
    ];

    private const OUTCOMES = [
        'success' => 'Geslaagd',
        'failed' => 'Mislukt',
        'challenged' => 'Extra controle',
        'throttled' => 'Begrensd',
        'unavailable' => 'Niet beschikbaar',
        'invalid' => 'Ongeldig',
        'requested' => 'Aangevraagd',
    ];

    public function handle(): int
    {
        if (PHP_SAPI !== 'cli' || ! app()->runningInConsole()) {
            return self::FAILURE;
        }
        $minutes = $this->boundedOption('minutes', 1440);
        $limit = $this->boundedOption('limit', 200);
        if ($minutes === null || $limit === null) {
            $this->error('Kies gehele getallen van 1 tot 1440 voor --minutes en van 1 tot 200 voor --limit.');

            return self::INVALID;
        }

        $end = now('UTC')->startOfSecond();
        $start = $end->copy()->subMinutes($minutes);
        try {
            [$totals, $signals, $rows] = DB::transaction(function () use ($start, $end, $limit): array {
                $window = DB::table('authentication_events')->whereBetween('last_at', [$start, $end]);
                $totals = array_fill_keys(array_keys(self::OUTCOMES), 0);
                foreach ((clone $window)->select('outcome')->selectRaw('SUM(attempts) AS amount')->groupBy('outcome')->get() as $row) {
                    $key = isset(self::OUTCOMES[$row->outcome]) ? $row->outcome : 'other';
                    $totals[$key] = ($totals[$key] ?? 0) + (int) $row->amount;
                }

                $negative = (clone $window)->whereIn('outcome', ['failed', 'invalid', 'throttled']);
                $signals = [];
                if ($totals['throttled'] > 0) {
                    $signals[] = 'Begrensde pogingen in de hele periode · '.$totals['throttled'];
                }
                foreach ($this->ranked($negative, 'account_tag', 'SUM(attempts)', 10) as $row) {
                    $signals[] = 'Veel pogingen op doel '.$this->tag($row->tag).' · '.(int) $row->amount.' pogingen';
                }
                foreach ($this->ranked($negative, 'source_tag', 'COUNT(DISTINCT account_tag)', 5) as $row) {
                    $signals[] = 'Eén bron '.$this->tag($row->tag).' · '.(int) $row->amount.' verschillende doelen';
                }
                foreach ($this->ranked($negative, 'account_tag', 'COUNT(DISTINCT source_tag)', 5) as $row) {
                    $signals[] = 'Eén doel '.$this->tag($row->tag).' · '.(int) $row->amount.' verschillende bronnen';
                }

                $rows = [];
                $events = $window->orderByDesc('last_at')->orderByDesc('id')->limit($limit)
                    ->get(['last_at', 'stage', 'outcome', 'actor_id', 'account_tag', 'source_tag', 'attempts']);
                foreach ($events as $event) {
                    $rows[] = [
                        preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', (string) $event->last_at) ? $event->last_at : '—',
                        self::STAGES[$event->stage] ?? 'Onbekend',
                        self::OUTCOMES[$event->outcome] ?? 'Onbekend',
                        (int) $event->actor_id > 0 ? (string) (int) $event->actor_id : 'onbekend',
                        $this->tag($event->account_tag),
                        $this->tag($event->source_tag),
                        (int) $event->attempts,
                    ];
                }

                return [$totals, $signals, $rows];
            });
        } catch (Throwable) {
            $this->error('Het aanmeldrapport is niet beschikbaar. Controleer de installatie via de beheerconsole.');

            return self::FAILURE;
        }

        $this->info('Aanmeldactiviteit voor de hele installatie');
        $this->line($start->toDateTimeString().' t/m '.$end->toDateTimeString().' UTC');
        $this->line('Bundels tellen volledig mee op het tijdstip van hun laatste poging.');
        $this->line('Totaal aantal pogingen · '.array_sum($totals));
        foreach ($totals as $key => $count) {
            $this->line((self::OUTCOMES[$key] ?? 'Overig').' · '.$count);
        }
        $this->newLine();
        $this->info('Signalen voor onderzoek');
        $this->line('Mislukte, ongeldige en begrensde pogingen tellen mee. Een signaal bewijst geen aanval.');
        $this->line('Maximaal vijf per patroon vanaf 10 pogingen, 5 verschillende doelen of 5 verschillende bronnen.');
        foreach ($signals ?: ['Geen signalen binnen deze periode.'] as $signal) {
            $this->line($signal);
        }
        $this->newLine();
        $this->info('Laatste gebeurtenissen');
        if ($rows === []) {
            $this->line('Geen aanmeldactiviteit binnen deze periode.');
        } else {
            $this->table(['Tijd (UTC)', 'Stap', 'Resultaat', 'Actor-ID', 'Doeltag', 'Brontag', 'Aantal'], $rows);
        }

        return self::SUCCESS;
    }

    private function boundedOption(string $name, int $maximum): ?int
    {
        $raw = $this->option($name);
        if ((! is_string($raw) && ! is_int($raw)) || ! preg_match('/\A[1-9][0-9]{0,3}\z/', (string) $raw)) {
            return null;
        }

        return (int) $raw <= $maximum ? (int) $raw : null;
    }

    /**
     * Group by the full tag. Prefixes are only for display.
     *
     * @return list<\stdClass>
     */
    private function ranked(Builder $window, string $column, string $aggregate, int $minimum): array
    {
        return (clone $window)->whereNotNull($column)->select($column.' as tag')
            ->selectRaw($aggregate.' AS amount')->groupBy($column)->havingRaw($aggregate.' >= ?', [$minimum])
            ->orderByDesc('amount')->orderBy($column)->limit(5)->get()->all();
    }

    private function tag(?string $value): string
    {
        return $value !== null && preg_match('/\A[a-f0-9]{64}\z/i', $value) ? substr($value, 0, 12) : '—';
    }
}
