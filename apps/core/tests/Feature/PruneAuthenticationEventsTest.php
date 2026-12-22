<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PruneAuthenticationEventsTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'security:prune-authentication-events';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2030-10-28 12:00:30', 'UTC'));
    }

    public function test_it_uses_the_last_attempt_and_keeps_the_exact_utc_boundary(): void
    {
        $expired = $this->eventRow('2030-09-28 12:00:29');
        $boundary = $this->eventRow('2030-09-28 12:00:30');
        $recent = $this->eventRow('2030-09-28 12:00:31');
        $bucket = $this->eventRow('2030-09-28 12:00:45', '2030-09-28 12:00:05');
        DB::table('authentication_events')->insert([$expired, $boundary, $recent, $bucket]);

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutput('AUTHENTICATION_EVENTS_DRY_RUN eligible=1 more=0')->assertSuccessful();
        $this->assertDatabaseCount('authentication_events', 4);
        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_PRUNED deleted=1 more=0')->assertSuccessful();
        $this->assertDatabaseMissing('authentication_events', ['id' => $expired['id']]);
        foreach ([$boundary, $recent, $bucket] as $kept) {
            $this->assertDatabaseHas('authentication_events', ['id' => $kept['id'], 'attempts' => $kept['attempts']]);
        }
        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_PRUNED deleted=0 more=0')->assertSuccessful();
    }

    public function test_a_bucket_refreshed_between_selection_and_delete_survives(): void
    {
        $bucket = $this->eventRow('2030-09-28 12:00:28', '2030-09-28 12:00:04');
        DB::table('authentication_events')->insert($bucket);
        $refreshed = false;
        DB::listen(function (QueryExecuted $query) use ($bucket, &$refreshed): void {
            $sql = strtolower($query->sql);
            if (! $refreshed && str_starts_with($sql, 'select') && str_contains($sql, 'authentication_events')
                && str_contains($sql, 'last_at') && str_contains($sql, 'order by')) {
                $refreshed = true;
                DB::table('authentication_events')->where('id', $bucket['id'])
                    ->update(['last_at' => '2030-09-28 12:00:30', 'attempts' => 3]);
            }
        });

        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_PRUNED deleted=0 more=0')->assertSuccessful();
        $this->assertTrue($refreshed);
        $this->assertDatabaseHas('authentication_events', ['id' => $bucket['id'], 'attempts' => 3]);
    }

    public function test_large_backlogs_are_bounded_and_drained_oldest_first(): void
    {
        for ($batch = 0; $batch < 20; $batch++) {
            $rows = [];
            for ($index = 0; $index < 50; $index++) {
                $rows[] = $this->eventRow('2030-09-01 09:00:00');
            }
            DB::table('authentication_events')->insert($rows);
        }
        $last = $this->eventRow('2030-09-27 09:00:00');
        DB::table('authentication_events')->insert($last);

        $this->artisan(self::COMMAND, ['--dry-run' => true])
            ->expectsOutput('AUTHENTICATION_EVENTS_DRY_RUN eligible=1000 more=1')->assertSuccessful();
        $this->assertDatabaseCount('authentication_events', 1001);
        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_PRUNED deleted=1000 more=1')->assertSuccessful();
        $this->assertDatabaseCount('authentication_events', 1);
        $this->assertDatabaseHas('authentication_events', ['id' => $last['id']]);
        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_PRUNED deleted=1 more=0')->assertSuccessful();
        $this->assertDatabaseCount('authentication_events', 0);
    }

    public function test_the_command_can_run_before_the_table_migration(): void
    {
        Schema::shouldReceive('hasTable')->once()->with('authentication_events')->andReturn(false);
        $this->artisan(self::COMMAND)->expectsOutput('AUTHENTICATION_EVENTS_SKIPPED table_missing')->assertSuccessful();
    }

    public function test_storage_errors_fail_the_command_without_showing_exception_contents(): void
    {
        Schema::shouldReceive('hasTable')->once()->with('authentication_events')
            ->andThrow(new RuntimeException('synthetic-sensitive-marker'));
        $this->artisan(self::COMMAND)
            ->expectsOutput('AUTHENTICATION_EVENTS_PRUNE_FAILED')
            ->doesntExpectOutputToContain('synthetic-sensitive-marker')
            ->assertFailed();
    }

    public function test_a_single_hourly_utc_run_is_scheduled(): void
    {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            static fn (Event $event): bool => str_contains((string) $event->command, self::COMMAND),
        ));
        $this->assertCount(1, $events);
        $this->assertSame('17 * * * *', $events[0]->getExpression());
        $this->assertSame('UTC', $events[0]->timezone);
        $this->assertStringNotContainsString('--dry-run', (string) $events[0]->command);
    }

    /** @return array<string, int|string|null> */
    private function eventRow(string $last, ?string $first = null): array
    {
        $id = (string) Str::uuid();

        return [
            'id' => $id,
            'stage' => 'login',
            'outcome' => $first === null ? 'failed' : 'throttled',
            'attempts' => $first === null ? 1 : 2,
            'first_at' => $first ?? $last,
            'last_at' => $last,
            'bucket_tag' => $first === null ? null : hash('sha256', $id),
        ];
    }
}
