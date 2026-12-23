<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PrivacyPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_both_pages_work_before_login_with_only_public_contact_information(): void
    {
        config([
            'privacy.operator' => 'Verenigingsdienst',
            'privacy.contact' => 'privacy@example.test',
            'security_alerts.recipient' => 'alerts@example.test',
            'session.lifetime' => 45,
            'session.expire_on_close' => true,
        ]);
        foreach (['privacy', 'cookies'] as $page) {
            $response = $this->get('/'.$page);
            $response->assertOk()->assertDontSee('alerts@example.test')
                ->assertInertia(fn (Assert $view) => $view->component('legal/'.$page)
                    ->where('auth.user', null)
                    ->where('organisationContext', null)
                    ->where('legal.operator', 'Verenigingsdienst')
                    ->where('legal.contact', 'privacy@example.test')
                    ->where('legal.sessionMinutes', 45)
                    ->where('legal.closeOnExit', true)
                    ->where('legal.rememberDays', 400)
                    ->where('legal.sessionCookie', config('session.cookie'))
                    ->missing('organisations'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
        $this->assertGuest();
        $this->get('/gdpr')->assertRedirect('/privacy');
        $this->get('/privacybeleid')->assertRedirect('/privacy');
        $this->get('/cookiebeleid')->assertRedirect('/cookies');
    }

    public function test_a_signed_in_visitor_can_read_the_same_notice_and_cannot_override_the_contact(): void
    {
        $actor = User::factory()->create();
        config(['privacy.contact' => "bad\nheader", 'security_alerts.recipient' => 'private@example.test']);
        $this->actingAs($actor)->get('/privacy?contact=someone%40example.test')
            ->assertOk()->assertDontSee('private@example.test')
            ->assertInertia(fn (Assert $view) => $view->component('legal/privacy')
                ->where('auth.user.id', $actor->id)->where('legal.contact', null));
    }

    public function test_the_server_ignores_saved_display_values_without_a_current_opt_in(): void
    {
        $this->withUnencryptedCookies(['appearance' => 'dark', 'sidebar_state' => 'false']);
        foreach (['', 'v1.essential', 'true', 'v0.preferences', 'v1.d', 'v1.di', 'v1.n', 'v1.ni', 'v1.preferences'] as $choice) {
            $allowed = in_array($choice, ['v1.d', 'v1.di', 'v1.preferences'], true);
            $response = $this->withUnencryptedCookie('kampilo_choice', $choice)->get('/cookies');
            $response->assertOk()->assertInertia(fn (Assert $view) => $view->where('sidebarOpen', ! $allowed));
            $response->assertSee("const appearance = '".($allowed ? 'dark' : 'system')."';", false);
        }
        $this->withUnencryptedCookie('appearance', 'unexpected')->get('/cookies')
            ->assertSee("const appearance = 'system';", false);
    }
}
