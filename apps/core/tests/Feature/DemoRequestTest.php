<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DemoRequestTest extends TestCase
{
    use RefreshDatabase;

    private const LIVE = 'https://core.example.test';

    private const DEV = 'https://dev.example.test';

    private const CONTROL_LIVE = 'https://manager.example.test/api/v1/demo-requests';

    private const CONTROL_DEV = 'https://manager.dev.example.test/api/v1/demo-requests';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function pairing(string $origin): void
    {
        config([
            'app.url' => $origin, 'control_onboarding.core_origin' => $origin,
            'control_onboarding.origin' => $origin === self::LIVE ? 'https://manager.example.test' : 'https://manager.dev.example.test',
            'control_onboarding.production' => $origin === self::LIVE,
        ]);
    }

    public function test_untrusted_or_cross_environment_settings_do_not_forward_data(): void
    {
        Http::fake();
        $this->pairing(self::DEV);
        config(['control_onboarding.core_origin' => self::LIVE]);
        $this->postJson(self::DEV.'/api/v1/demo-requests', $this->payload())->assertServiceUnavailable();
        config(['control_onboarding.core_origin' => self::DEV, 'control_onboarding.origin' => 'http://manager.dev.example.test']);
        $this->postJson(self::DEV.'/api/v1/demo-requests', $this->payload())->assertServiceUnavailable();
        Http::assertNothingSent();
    }

    private function payload(): array
    {
        return ['request_id' => (string) Str::uuid7(), 'name' => 'Synthetische aanvrager', 'organisation' => 'Demo test', 'email' => 'fixture@example.test', 'phone' => '+32 470 12 34 56', 'website' => ''];
    }

    public function test_demo_root_is_public_and_does_not_create_accounts(): void
    {
        foreach ([self::LIVE => false, self::DEV => true] as $origin => $testEnvironment) {
            $this->pairing($origin);
            $this->get($origin.'/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('demo/request')
                ->where('demoAccepted', false)->where('testEnvironment', $testEnvironment));
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_forwards_only_bounded_input_fixed_origin_and_key_then_confirms(): void
    {
        $this->pairing(self::LIVE);
        Http::preventStrayRequests();
        Http::fake([self::CONTROL_LIVE => Http::response(['accepted' => true, 'replayed' => false], 202)]);
        $payload = $this->payload();
        $this->post(self::LIVE.'/demo-requests', $payload)->assertRedirect('/')->assertSessionHas('demoAccepted', true);
        Http::assertSent(fn ($request) => $request->url() === self::CONTROL_LIVE && $request->header('Idempotency-Key') === [$payload['request_id']] && ! isset($request['request_id']) && $request['email'] === 'fixture@example.test');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_api_confirms_accepted_request_without_creating_an_account(): void
    {
        $this->pairing(self::DEV);
        Http::preventStrayRequests();
        Http::fake([self::CONTROL_DEV => Http::response(['accepted' => true, 'replayed' => false], 202)]);
        $payload = $this->payload();
        $this->postJson(self::DEV.'/api/v1/demo-requests', $payload, ['X-Forwarded-Host' => 'core.example.test'])
            ->assertAccepted()->assertExactJson(['accepted' => true])->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === self::CONTROL_DEV && $request->header('Idempotency-Key') === [$payload['request_id']]);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_uncertain_or_redirected_response_does_not_claim_acceptance(): void
    {
        $this->pairing(self::DEV);
        Http::preventStrayRequests();
        Http::fake([self::CONTROL_DEV => Http::response('', 302, ['Location' => 'http://127.0.0.1/'])]);
        $this->from(self::DEV.'/')->post(self::DEV.'/demo-requests', $this->payload())
            ->assertRedirect(self::DEV.'/')->assertSessionHasErrors('request')->assertSessionMissing('demoAccepted');
        Http::assertSentCount(1);
    }

    public function test_demo_public_api_errors_and_invalid_fields_are_safe(): void
    {
        $this->pairing(self::DEV);
        Http::preventStrayRequests();
        Http::fake([self::CONTROL_DEV => Http::response(['accepted' => false], 503)]);
        $this->postJson(self::DEV.'/api/v1/demo-requests', $this->payload())->assertStatus(503);
        $this->postJson(self::DEV.'/api/v1/demo-requests', array_replace($this->payload(), ['phone' => 'bad']))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
        Http::assertSentCount(1);
    }

    public function test_unregistered_core_origin_does_not_send_demo_data(): void
    {
        config(['app.url' => 'https://preview.example.test']);
        Http::fake();

        $this->postJson('https://preview.example.test/api/v1/demo-requests', $this->payload())->assertServiceUnavailable();

        Http::assertNothingSent();
    }
}
