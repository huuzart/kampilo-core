<?php

namespace Tests\Feature;

use App\Models\User;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Tests\TestCase;

final class PrivilegedMfaPolicyTest extends TestCase
{
    private const DEV_ORIGIN = 'https://dev.example.test';

    public function test_dev_reuses_verified_browser_mfa_for_twenty_four_hours(): void
    {
        $this->useDevProfile();
        $mfa = app(PrivilegedMfa::class);
        $actor = $this->actor();
        $request = $this->browser(self::DEV_ORIGIN);

        $this->assertFalse($mfa->verified($request, $actor));
        $this->assertNull($mfa->browserExpiry($request, $actor));
        $mfa->record($request, $actor);
        $until = $mfa->browserExpiry($request, $actor);
        $this->assertSame($request->session()->get(PrivilegedMfa::SESSION_KEY)['verified_at'] + 86400, $until);
        $this->travel(1439)->minutes();
        $this->assertTrue($mfa->verified($request, $actor));
        $this->assertSame($until, $mfa->browserExpiry($request, $actor));
        $this->travel(1)->minute();
        $this->assertNull($mfa->browserExpiry($request, $actor));
        $this->assertFalse($mfa->verified($request, $actor));
    }

    public function test_production_and_other_origins_keep_the_fifteen_minute_limit(): void
    {
        $this->useDevProfile();
        $mfa = app(PrivilegedMfa::class);
        $actor = $this->actor();
        $dev = $this->browser(self::DEV_ORIGIN);
        $other = $this->browser('https://other.example.test');
        $mfa->record($dev, $actor);
        $mfa->record($other, $actor);
        $this->travel(14)->minutes();
        $this->assertTrue($mfa->verified($other, $actor));
        $this->travel(1)->minute();
        $this->assertTrue($mfa->verified($dev, $actor));
        $this->assertFalse($mfa->verified($other, $actor));

        config(['control_onboarding.production' => true]);
        $this->assertFalse($mfa->verified($dev, $actor));

        config(['control_onboarding.production' => false, 'session.dev_mfa_origin' => null]);
        $this->assertFalse($mfa->verified($dev, $actor));

        $this->useDevProfile();
        config(['control_onboarding.core_origin' => 'https://other.example.test']);
        $this->assertFalse($mfa->verified($dev, $actor));
    }

    public function test_dev_proof_remains_bound_to_the_same_account_and_mfa_configuration(): void
    {
        $this->useDevProfile();
        $mfa = app(PrivilegedMfa::class);
        $actor = $this->actor();
        $request = $this->browser(self::DEV_ORIGIN);
        $mfa->record($request, $actor);
        $this->travel(16)->minutes();
        $this->assertTrue($mfa->verified($request, $actor));

        $other = clone $actor;
        $other->id = 2;
        $this->assertFalse($mfa->verified($request, $other));

        $actor->two_factor_secret = encrypt('another-synthetic-secret');
        $this->assertFalse($mfa->verified($request, $actor));
    }

    private function actor(): User
    {
        return User::factory()->make([
            'id' => 1,
            'two_factor_secret' => encrypt('synthetic-secret'),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    private function browser(string $origin): Request
    {
        $request = Request::create($origin);
        $request->setLaravelSession(new Store('test-session', new ArraySessionHandler(120)));

        return $request;
    }

    private function useDevProfile(): void
    {
        config([
            'app.url' => self::DEV_ORIGIN,
            'session.dev_mfa_origin' => self::DEV_ORIGIN,
            'control_onboarding.production' => false,
            'control_onboarding.management' => 'control',
            'control_onboarding.core_origin' => self::DEV_ORIGIN,
        ]);
    }
}
