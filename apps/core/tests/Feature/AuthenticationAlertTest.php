<?php

namespace Tests\Feature;

use App\Mail\AuthenticationSpike;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AuthenticationAlertTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'security:check-authentication';
    private const RECIPIENT = 'security-alerts@example.test';
    private const SOURCE = '192.0.2.41';
    private const OTHER_SOURCE = '198.51.100.27';
    private const TARGET = 'member@example.test';
    private const OTHER_TARGET = 'other@example.test';
    private const THIRD_TARGET = 'third@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-02-14 08:00:30', 'UTC'));
        config([
            'mail.default' => 'array',
            'security_alerts.recipient' => self::RECIPIENT,
            'security_alerts.threshold' => 20,
        ]);
        Mail::fake();
    }

    public function test_alert_subject_and_message_show_the_configured_installation_not_the_request_host(): void
    {
        config(['security_alerts.environment' => 'dev']);
        $mail = new AuthenticationSpike(10, 4, 6, 2, 1, '2026-01-01 10:00:00', '2026-01-01 10:05:00');
        $this->assertStringContainsString('Core DEV', $mail->envelope()->subject);
        $this->assertStringContainsString('Core DEV', $mail->render());
        config(['security_alerts.environment' => 'other.invalid']);
        $this->assertStringNotContainsString('Core DEV', $mail->envelope()->subject);
        $this->assertStringNotContainsString('other.invalid', $mail->render());
    }

    public function test_a_peak_between_two_scheduler_ticks_is_reported_once(): void
    {
        config(['security_alerts.threshold' => 10]);
        $this->event('login', 'failed', attempts: 9, ago: 325);
        $this->event('mfa', 'throttled', ago: 30);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertSent(AuthenticationSpike::class, 1);
        Mail::assertSent(AuthenticationSpike::class, fn (AuthenticationSpike $mail) =>
            $mail->attempts === 10 && $mail->untilUtc === now('UTC')->subSeconds(30)->toDateTimeString());
    }

    public function test_an_old_burst_and_a_new_attempt_outside_its_window_stay_separate(): void
    {
        config(['security_alerts.threshold' => 10]);
        $this->event('login', 'failed', attempts: 9, ago: 330);
        $this->event('mfa', 'throttled', ago: 30);
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_attempts_from_the_http_log_reach_the_scheduled_check_without_mail_on_the_login_path(): void
    {
        config(['security_alerts.threshold' => 10]);
        $input = ['email' => self::TARGET, 'password' => 'synthetic-invalid-credential'];
        for ($i = 0; $i < 9; $i++) {
            $this->postJson(route('login.store'), $input)->assertStatus($i < 4 ? 422 : 429);
        }
        $this->artisan(self::COMMAND)->assertSuccessful();
        Mail::assertNothingSent();
        $this->postJson(route('login.store'), $input)->assertStatus(429);
        Mail::assertNothingSent();
        $this->artisan(self::COMMAND)->assertSuccessful();

        Mail::assertSent(AuthenticationSpike::class, 1);
        Mail::assertSent(AuthenticationSpike::class, fn (AuthenticationSpike $mail) =>
            $mail->attempts === 10 && $mail->failed === 4 && $mail->blocked === 6 && $mail->targets === 1);
    }

    public function test_empty_old_and_non_counting_events_do_not_turn_nineteen_attempts_into_an_alert(): void
    {
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertNothingSent();

        $this->event('login', 'throttled', attempts: 20, ago: 301);
        $this->event('login', 'success');
        $this->event('login', 'challenged');
        $this->event('mfa', 'invalid');
        $this->event('reset', 'unavailable');
        $this->event('login', 'throttled', attempts: 19, ago: 299);

        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_ten_attempts_in_five_minutes_alert_only_when_the_tenth_arrives(): void
    {
        config(['security_alerts.threshold' => 10]);
        $this->event('login', 'failed', ago: 301);
        $this->event('reset', 'throttled', attempts: 9, ago: 299);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertNothingSent();

        $this->event('mfa', 'failed', target: null);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertSent(AuthenticationSpike::class, 1);
        Mail::assertSent(AuthenticationSpike::class, fn (AuthenticationSpike $mail) =>
            $mail->attempts === 10 && $mail->failed === 1 && $mail->blocked === 9);
    }

    public function test_the_threshold_counts_bundled_attempts_and_sends_only_aggregates_to_the_configured_recipient(): void
    {
        $actor = User::factory()->create(['email' => self::OTHER_TARGET, 'name' => 'SyntheticAuditMember']);
        $this->event('login', 'failed');
        $this->event('login', 'failed', target: self::OTHER_TARGET);
        $this->event('mfa', 'failed', target: null);
        $this->event('privileged_mfa', 'failed', target: null);
        $this->event('reset', 'failed', target: self::THIRD_TARGET, source: self::OTHER_SOURCE);
        $this->event('login', 'success', target: self::OTHER_TARGET, actor: $actor->id);
        $this->event('login', 'throttled', attempts: 8, ago: 295, target: null);
        $this->event('mfa', 'throttled', attempts: 7, target: null, source: null);
        $this->event('reset', 'failed', ago: 301, target: 'expired@example.test', source: '203.0.113.8');

        $this->artisan(self::COMMAND)->assertExitCode(0);

        Mail::assertSent(AuthenticationSpike::class, 1);
        Mail::assertNothingQueued();
        Mail::assertSent(AuthenticationSpike::class, function (AuthenticationSpike $mail) use ($actor): bool {
            $this->assertTrue($mail->hasTo(self::RECIPIENT));
            $this->assertCount(1, $mail->to);
            $this->assertEmpty($mail->cc);
            $this->assertEmpty($mail->bcc);
            $this->assertSame(20, $mail->attempts);
            $this->assertSame(5, $mail->failed);
            $this->assertSame(15, $mail->blocked);
            $this->assertSame(2, $mail->sources);
            $this->assertSame(3, $mail->targets);
            $this->assertTrue(Carbon::parse($mail->fromUtc, 'UTC')->equalTo(now('UTC')->subMinutes(5)));
            $this->assertTrue(Carbon::parse($mail->untilUtc, 'UTC')->equalTo(now('UTC')));

            $body = $mail->render();
            $this->assertMatchesRegularExpression('/(?<!\d)20(?!\d)/', strip_tags($body));
            foreach ([$actor->name, self::TARGET, self::OTHER_TARGET, self::THIRD_TARGET, self::SOURCE, self::OTHER_SOURCE] as $value) {
                $this->assertStringNotContainsStringIgnoringCase($value, $body);
            }
            foreach (DB::table('authentication_events')->get() as $row) {
                $this->assertStringNotContainsString($row->id, $body);
                foreach ([$row->account_tag, $row->source_tag, $row->bucket_tag] as $tag) {
                    if ($tag !== null) {
                        // Reject even the shortened tags used in the operator's console report.
                        $this->assertStringNotContainsStringIgnoringCase(substr($tag, 0, 12), $body);
                    }
                }
            }

            return true;
        });
    }

    public function test_cooldown_is_installation_wide_and_a_later_wave_can_send_again(): void
    {
        $this->event('login', 'throttled', attempts: 20);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertSent(AuthenticationSpike::class, 1);

        $this->travel(29)->minutes();
        $this->event('reset', 'throttled', attempts: 21, target: self::OTHER_TARGET, source: self::OTHER_SOURCE);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertSent(AuthenticationSpike::class, 1);

        $this->travel(6)->minutes();
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertSent(AuthenticationSpike::class, 1);
        $this->event('login', 'throttled', attempts: 22, target: self::THIRD_TARGET);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        Mail::assertSent(AuthenticationSpike::class, 2);
        Mail::assertSent(AuthenticationSpike::class, fn (AuthenticationSpike $mail) => $mail->attempts === 22);
    }

    public function test_an_empty_recipient_disables_alert_delivery_even_above_the_threshold(): void
    {
        config(['security_alerts.recipient' => '']);
        $this->event('login', 'throttled', attempts: 24);
        $this->artisan(self::COMMAND)->assertExitCode(0);

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_a_closed_window_and_malformed_recipient_cannot_send_mail(): void
    {
        config(['security_alerts.threshold' => 10]);
        $this->event('login', 'failed', attempts: 10, ago: 300);
        $this->artisan(self::COMMAND)->assertExitCode(0);
        $this->event('login', 'failed', attempts: 10);
        config(['security_alerts.recipient' => 'first@example.test,second@example.test']);
        $this->artisan(self::COMMAND)->assertExitCode(1);
        Mail::assertNothingSent();
    }

    private function event(
        string $stage,
        string $outcome,
        int $attempts = 1,
        int $ago = 0,
        ?string $target = self::TARGET,
        ?string $source = self::SOURCE,
        ?int $actor = null,
    ): void {
        $id = (string) Str::uuid7();
        DB::table('authentication_events')->insert([
            'id' => $id,
            'stage' => $stage,
            'outcome' => $outcome,
            'actor_id' => $actor,
            'account_tag' => $target === null ? null : hash_hmac('sha256', $target, 'synthetic-alert-fixture'),
            'source_tag' => $source === null ? null : hash_hmac('sha256', $source, 'synthetic-alert-fixture'),
            'bucket_tag' => $outcome === 'throttled' ? hash_hmac('sha256', $id, 'synthetic-alert-fixture') : null,
            'attempts' => $attempts,
            'first_at' => now('UTC')->subSeconds($ago)->toDateTimeString(),
            'last_at' => now('UTC')->subSeconds($ago)->toDateTimeString(),
        ]);
    }
}
