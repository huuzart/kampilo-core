<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use App\Security\AccessPolicy;
use App\Security\DenyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

final class DefaultAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_binding_blocks_even_an_active_membership(): void
    {
        config(['control_onboarding.management' => 'control']);
        $user = User::factory()->create();
        $org = Organisation::query()->create(['name' => 'Example']);
        Membership::query()->create(['organisation_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $policy = app(AccessPolicy::class);
        $this->assertInstanceOf(DenyAccess::class, $policy);
        $this->assertFalse($policy->organisationAllowed($org->id));
        $this->assertFalse($policy->allows($org->id, 'example.app'));
        $this->assertNull($policy->source($org->id, 'example.app'));
        $this->actingAs($user)->getJson('/organisations/'.$org->id)->assertForbidden();
        $this->getJson('/organisations')->assertJsonPath('organisations.0.status', 'license_blocked');
    }
}
