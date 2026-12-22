<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AuthenticationActivityTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'security:authentication-report';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-02-14 08:00:30', 'UTC'));
    }

    public function test_report_is_discovered_and_defaults_to_a_fifteen_minute_window(): void
    {
        $text = $this->report();
        $this->assertStringContainsString('2030-02-14 07:45:30 t/m 2030-02-14 08:00:30 UTC', $text);
        $this->assertStringContainsString('Totaal aantal pogingen · 0', $text);
        $this->assertStringContainsString('Geen signalen binnen deze periode.', $text);
        $this->assertStringContainsString('Geen aanmeldactiviteit binnen deze periode.', $text);
        $this->assertDatabaseCount('authentication_events', 0);
    }

    public function test_time_and_line_bounds_reject_invalid_values_without_echoing_input(): void
    {
        foreach ([
            ['--minutes' => '0'], ['--minutes' => '1441'], ['--minutes' => '1.5'],
            ['--limit' => '-1'], ['--limit' => '201'], ['--limit' => '0'],
            ['--minutes' => 'operator@example.test'], ['--limit' => '5e1'],
        ] as $options) {
            $this->assertSame(2, Artisan::call(self::COMMAND, $options));
            $text = Artisan::output();
            $this->assertStringContainsString('Kies gehele getallen', $text);
            $this->assertStringNotContainsString('operator@example.test', $text);
        }
        $this->report(['--minutes' => '1440', '--limit' => '200']);
        $this->report(['--minutes' => '1', '--limit' => '1']);
    }

    public function test_last_activity_orders_the_details_and_full_bundle_counts_survive_a_small_limit(): void
    {
        $actor = User::factory()->create(['email' => 'synthetic-operator@example.test']);
        $target = $this->tag('synthetic-operator@example.test');
        $source = $this->tag('192.0.2.14');
        $older = $this->tag('other');
        // Insert in a different order than last_at. Exercise both inclusive edges and a future row.
        $this->event(0, 'success', $target, $source, stage: 'privileged_mfa', actor: $actor->id);
        $this->event(901, 'invalid');
        $this->event(900, 'throttled', $older, $source, attempts: 4, firstAgo: 921);
        $this->event(-1, 'failed');
        $this->event(40, 'challenged', $older, $source);

        $before = DB::table('authentication_events')->orderBy('id')->get()->toArray();
        $text = $this->report(['--limit' => '1']);
        $this->assertStringContainsString('Totaal aantal pogingen · 6', $text);
        $this->assertStringContainsString('Geslaagd · 1', $text);
        $this->assertStringContainsString('Extra controle · 1', $text);
        $this->assertStringContainsString('Ongeldig · 0', $text);
        $this->assertStringContainsString('Mislukt · 0', $text);
        $this->assertStringContainsString('Begrensde pogingen in de hele periode · 4', $text);
        $this->assertStringContainsString('Extra MFA', $text);
        $this->assertMatchesRegularExpression('/\|\s*'.$actor->id.'\s*\|/', $text);
        $this->assertStringContainsString(substr($target, 0, 12), $text);
        $this->assertStringContainsString(substr($source, 0, 12), $text);
        foreach ([$actor->email, '192.0.2.14', substr($target, 0, 13), substr($source, 0, 13), substr($older, 0, 12)] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
        $this->assertEquals($before, DB::table('authentication_events')->orderBy('id')->get()->toArray());
    }

    public function test_signals_count_distinct_full_tags_and_negative_attempts_only(): void
    {
        $source = $this->tag('one-source');
        $target = $this->tag('one-target');
        foreach (range(1, 5) as $n) {
            // Different full tags deliberately share a display prefix.
            $a = str_repeat('a', 63).$n;
            $b = str_repeat('b', 63).$n;
            $this->event(100 + $n, 'failed', $a, $source);
            $this->event(60 + $n, 'invalid', $target, $b, stage: 'mfa');
        }
        $this->event(40, 'throttled', $target, str_repeat('b', 63).'1', attempts: 5);
        $this->event(9, 'unavailable', $target, $source);
        $this->event(7, 'challenged', $target, $source);
        $this->event(1, 'failed', null, null, stage: 'reset');
        $text = $this->report(['--limit' => '1']);
        $this->assertStringContainsString('Veel pogingen op doel '.substr($target, 0, 12).' · 10 pogingen', $text);
        $this->assertStringContainsString('Eén bron '.substr($source, 0, 12).' · 5 verschillende doelen', $text);
        $this->assertStringContainsString('Eén doel '.substr($target, 0, 12).' · 5 verschillende bronnen', $text);
        $this->assertStringContainsString('Een signaal bewijst geen aanval.', $text);
        $this->assertStringContainsString('Wachtwoordherstel', $text);
        $this->assertStringContainsString('onbekend', $text);
        $this->assertStringNotContainsString($source, $text);
        $this->assertStringNotContainsString($target, $text);
    }

    public function test_below_threshold_and_unknown_tags_do_not_create_patterns(): void
    {
        foreach (range(1, 9) as $n) {
            $this->event($n, 'failed', $this->tag('target'), $this->tag('source'));
            $this->event($n, 'invalid');
        }
        $this->event(0, 'unavailable', str_repeat('z', 64));
        $text = $this->report();
        $this->assertStringContainsString('Geen signalen binnen deze periode.', $text);
        $this->assertStringNotContainsString('zzzz', $text);
        $this->assertStringContainsString('Totaal aantal pogingen · 19', $text);
    }

    private function tag(string $value): string
    {
        return hash_hmac('sha256', $value, 'synthetic-test');
    }

    private function event(
        int $ago,
        string $outcome,
        ?string $account = null,
        ?string $source = null,
        int $attempts = 1,
        string $stage = 'login',
        ?int $actor = null,
        ?int $firstAgo = null,
    ): void {
        DB::table('authentication_events')->insert([
            'id' => (string) Str::uuid7(),
            'stage' => $stage,
            'outcome' => $outcome,
            'actor_id' => $actor,
            'account_tag' => $account,
            'source_tag' => $source,
            'attempts' => $attempts,
            'first_at' => now('UTC')->subSeconds($firstAgo ?? $ago),
            'last_at' => now('UTC')->subSeconds($ago),
        ]);
    }

    /** @param array<string,string> $options */
    private function report(array $options = []): string
    {
        $this->assertSame(0, Artisan::call(self::COMMAND, $options));

        return Artisan::output();
    }
}
