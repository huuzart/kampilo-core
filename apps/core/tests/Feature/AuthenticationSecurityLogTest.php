<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuthenticationSecurityLogTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'audit-login@example.test';
    private const UNKNOWN = 'audit-unknown@example.test';
    private const SOURCE = '192.0.2.41';
    private const OTHER_SOURCE = '198.51.100.27';
    private const PASSWORD = 'Synthetic-password-fixture-73';
    private const WRONG = 'Incorrect-password-fixture-46';
    private const RECOVERY = 'synthetic-recovery-71';
    private const INVALID_RECOVERY = 'incorrect-recovery-38';

    protected function setUp(): void
    {
        parent::setUp();
        // Use a deterministic clock for grouped requests and limiter expiry.
        $this->travelTo(now()->startOfMinute()->addSeconds(5));
        $this->withServerVariables(['REMOTE_ADDR' => self::SOURCE]);
    }

    public function test_password_login_records_the_authenticated_actor_once(): void
    {
        $user = User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $this->post(route('login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('authentication_events', 1);
        $event = $this->event('login', 'success');
        $this->assertSame($user->id, (int) $event->actor_id);
        $this->assertSame(1, (int) $event->attempts);
        $this->assertRedacted();
    }

    public function test_unknown_and_incorrect_passwords_have_the_same_response_and_no_actor(): void
    {
        User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $known = $this->postJson(route('login.store'), ['email' => self::EMAIL, 'password' => self::WRONG])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $first = $this->event('login', 'failed');
        $unknown = $this->postJson(route('login.store'), ['email' => self::UNKNOWN, 'password' => self::WRONG])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertSame($known->json(), $unknown->json());
        $this->assertGuest();
        $this->assertDatabaseCount('authentication_events', 2);
        $second = DB::table('authentication_events')->where('id', '!=', $first->id)->sole();
        foreach ([$first, $second] as $event) {
            $this->assertSame('login', $event->stage);
            $this->assertSame('failed', $event->outcome);
            $this->assertNull($event->actor_id);
            $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $event->account_tag);
            $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $event->source_tag);
        }
        $this->assertNotSame($first->account_tag, $second->account_tag);
        $this->assertSame($first->source_tag, $second->source_tag);
        $this->assertRedacted();
    }

    public function test_account_cooldown_follows_four_failures_across_sources_and_escalates_after_expiry(): void
    {
        User::factory()->create(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $wrong = ['email' => self::EMAIL, 'password' => self::WRONG];
        $correct = ['email' => self::EMAIL, 'password' => self::PASSWORD];

        for ($i = 0; $i < 4; $i++) {
            $this->from(route('login'))->post(route('login.store'), $wrong)
                ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertHeaderMissing('Retry-After');
        }
        $this->assertSame(4, DB::table('authentication_events')->where('stage', 'login')->where('outcome', 'failed')->count());
        $this->withServerVariables(['REMOTE_ADDR' => self::OTHER_SOURCE]);
        $this->from(route('login'))->post(route('login.store'), $correct)
            ->assertRedirect(route('login'))->assertSessionHasErrors('email')->assertHeader('Retry-After', '60');
        $blocked = $this->event('login', 'throttled');
        $failed = DB::table('authentication_events')->where('outcome', 'failed')->first();
        $this->assertNull($blocked->actor_id);
        $this->assertNotNull($blocked->account_tag);
        $this->assertSame($failed->account_tag, $blocked->account_tag);
        $this->assertNotSame($failed->source_tag, $blocked->source_tag);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->postJson(route('login.store'), $wrong)->assertStatus(422);
        $this->postJson(route('login.store'), $correct)->assertStatus(429)
            ->assertHeader('Retry-After', '600')->assertJsonPath('retry_after', 600);
        $this->assertSame(2, DB::table('authentication_events')->where('outcome', 'throttled')->count());
        $this->assertGuest();
        $this->assertRedacted();
    }

    public function test_source_limit_groups_only_the_rejected_requests_before_account_lookup(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson(route('login.store'), ['email' => "fixture-$i@example.test", 'password' => self::WRONG])
                ->assertStatus(422);
        }
        $this->assertDatabaseCount('authentication_events', 30);
        $firstAt = now();
        foreach ([self::EMAIL, self::UNKNOWN, 'fixture-other@example.test'] as $email) {
            $this->postJson(route('login.store'), ['email' => $email, 'password' => self::WRONG])
                ->assertStatus(429)->assertHeader('Retry-After');
        }

        $this->assertDatabaseCount('authentication_events', 31);
        $blocked = $this->event('login', 'throttled');
        $this->assertNull($blocked->actor_id);
        $this->assertNull($blocked->account_tag);
        $this->assertSame(DB::table('authentication_events')->where('outcome', 'failed')->value('source_tag'), $blocked->source_tag);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $blocked->source_tag);
        $this->assertSame(3, (int) $blocked->attempts);
        $this->assertTrue(Carbon::parse($blocked->first_at)->equalTo($firstAt));
        $this->assertTrue(Carbon::parse($blocked->last_at)->equalTo($firstAt));
        $this->travel(1)->seconds();
        $this->postJson(route('login.store'), ['email' => self::EMAIL, 'password' => self::WRONG])->assertStatus(429);
        $this->assertSame(2, DB::table('authentication_events')->where('outcome', 'throttled')->count());
        $this->assertGuest();
        $this->assertRedacted();
    }

    public function test_challenge_and_failed_recovery_are_distinct_from_completed_mfa(): void
    {
        $user = $this->challenge();
        $this->post(route('two-factor.login.store'), ['recovery_code' => self::INVALID_RECOVERY])
            ->assertRedirect()->assertSessionHasErrors();
        $this->assertGuest();
        $this->assertNull($this->event('mfa', 'failed')->actor_id);

        $this->post(route('two-factor.login.store'), ['recovery_code' => self::RECOVERY])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, (int) $this->event('mfa', 'success')->actor_id);
        $this->assertDatabaseCount('authentication_events', 3);
        $this->assertRedacted();
    }

    public function test_mfa_limit_blocks_a_valid_recovery_code_after_five_failures(): void
    {
        $this->challenge();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.login.store'), ['recovery_code' => self::INVALID_RECOVERY])
                ->assertRedirect()->assertSessionHasErrors();
        }
        $this->post(route('two-factor.login.store'), ['recovery_code' => self::RECOVERY])
            ->assertStatus(429)->assertHeader('Retry-After');

        $this->assertGuest();
        $this->assertSame(5, DB::table('authentication_events')->where('stage', 'mfa')->where('outcome', 'failed')->count());
        $this->assertNull($this->event('mfa', 'throttled')->actor_id);
        $this->assertDatabaseCount('authentication_events', 7);
        $this->assertRedacted();
    }

    private function challenge(): User
    {
        // Use Fortify's real recovery flow so no authenticator clock or external service is involved.
        $user = User::factory()->withTwoFactor()->create([
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'two_factor_recovery_codes' => encrypt(json_encode([self::RECOVERY], JSON_THROW_ON_ERROR)),
        ]);
        $this->post(route('login.store'), ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $user->id);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertGuest();
        $this->assertDatabaseCount('authentication_events', 1);
        $this->assertNull($this->event('login', 'challenged')->actor_id);

        return $user;
    }

    private function event(string $stage, string $outcome): object
    {
        return DB::table('authentication_events')->where('stage', $stage)->where('outcome', $outcome)->sole();
    }

    private function assertRedacted(): void
    {
        $stored = DB::table('authentication_events')->get()->toJson(JSON_THROW_ON_ERROR);
        foreach (['@example.test', self::SOURCE, self::OTHER_SOURCE, self::PASSWORD, self::WRONG, self::RECOVERY, self::INVALID_RECOVERY] as $value) {
            $this->assertStringNotContainsStringIgnoringCase($value, $stored);
        }
    }
}
