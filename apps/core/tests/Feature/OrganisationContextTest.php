<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\OrganisationRole;
use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OrganisationContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false]);
    }

    public function test_guests_cannot_list_or_resolve_organisations(): void
    {
        $organisation = $this->organisation('Private organisation');

        $this->get(route('organisations.index'))->assertRedirect(route('login'));
        $this->get(route('organisations.show', $organisation->id))->assertRedirect(route('login'));
        $this->getJson(route('organisations.show', $organisation->id))->assertUnauthorized();
    }

    public function test_list_contains_only_current_active_memberships_of_current_user(): void
    {
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $active = $this->organisation('A active');
        $revoked = $this->organisation('B revoked');
        $invited = $this->organisation('C invited');
        $foreign = $this->organisation('D foreign');
        $inactive = $this->organisation('E inactive', 'inactive');
        $this->join($actor, $active);
        $this->join($actor, $revoked, 'revoked');
        $this->join($actor, $invited, 'invited');
        $this->join($other, $foreign);
        $this->join($actor, $inactive);

        $this->actingAs($actor)->getJson(route('organisations.index'))->assertOk()->assertExactJson([
            'organisations' => [['id' => $active->id, 'name' => $active->name]],
        ])->assertHeader('Cache-Control', 'no-store, private');

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('organisations', 1)
            ->where('organisations.0.id', $active->id)
            ->where('organisations.0.name', $active->name));
    }

    public function test_user_without_memberships_receives_an_empty_workspace_choice(): void
    {
        $this->organisation('Unrelated organisation');

        $this->actingAs(User::factory()->create())->getJson(route('dashboard'))
            ->assertOk()->assertExactJson(['organisations' => []]);
    }

    public function test_web_and_cookie_json_share_the_same_workspace_projection(): void
    {
        $actor = User::factory()->create();
        $organisation = $this->organisation('Synthetic A');
        $this->join($actor, $organisation);

        $this->actingAs($actor)->get(route('organisations.show', $organisation->id))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('workspace')
            ->where('organisation', ['id' => $organisation->id, 'name' => $organisation->name])
            ->where('permissions', [])
            ->where('apps', []));

        $this->getJson(route('organisations.show', $organisation->id))->assertOk()->assertExactJson([
            'organisation' => ['id' => $organisation->id, 'name' => $organisation->name],
            'permissions' => [],
            'apps' => [],
        ])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_unknown_foreign_revoked_and_inactive_organisations_are_uniformly_absent(): void
    {
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $this->organisation('Private B');
        $revoked = $this->organisation('Revoked A');
        $inactive = $this->organisation('Inactive A', 'inactive');
        $this->join($other, $foreign);
        $this->join($actor, $revoked, 'revoked');
        $this->join($actor, $inactive);

        $this->actingAs($actor);
        foreach ([$foreign->id, $revoked->id, $inactive->id, (string) Str::uuid()] as $id) {
            $response = $this->getJson(route('organisations.show', $id))->assertNotFound();
            $response->assertDontSee($foreign->name)->assertDontSee($revoked->name)->assertDontSee($inactive->name);
            $this->assertArrayNotHasKey('organisation', $response->json());
        }
        $this->getJson('/organisations/not-a-uuid')->assertNotFound();
    }

    public function test_membership_revocation_is_enforced_on_the_next_request(): void
    {
        $actor = User::factory()->create();
        $organisation = $this->organisation('Synthetic A');
        $membership = $this->join($actor, $organisation);
        $this->grant($membership, ['core.organisation.manage']);
        $url = route('organisations.show', $organisation->id);

        $this->actingAs($actor)->getJson($url)->assertOk();
        $membership->update(['status' => 'revoked']);

        $this->getJson($url)->assertNotFound();
        $this->getJson(route('dashboard'))->assertExactJson(['organisations' => []]);
    }

    public function test_two_tabs_use_the_explicit_route_context_and_never_session_or_header_fallback(): void
    {
        $actor = User::factory()->create();
        $a = $this->organisation('A');
        $b = $this->organisation('B');
        $this->join($actor, $a);
        $this->join($actor, $b);

        $this->actingAs($actor)->withSession(['current_organisation_id' => $b->id])
            ->withHeader('X-Organisation-Id', $b->id)
            ->getJson(route('organisations.show', $a->id))
            ->assertOk()->assertJsonPath('organisation.id', $a->id)
            ->assertSessionHas('current_organisation_id', $b->id);

        $this->getJson(route('organisations.show', $b->id))->assertOk()->assertJsonPath('organisation.id', $b->id);
        $this->getJson(route('organisations.show', $a->id))->assertOk()->assertJsonPath('organisation.id', $a->id);
        $this->getJson('/organisations/current')->assertNotFound();
    }

    public function test_same_actor_has_distinct_current_permissions_in_a_and_b(): void
    {
        $actor = User::factory()->create();
        $a = $this->organisation('A');
        $b = $this->organisation('B');
        $aMembership = $this->join($actor, $a);
        $this->join($actor, $b);
        $this->grant($aMembership, ['core.users.view']);

        $this->actingAs($actor)->getJson(route('organisations.show', $a->id))
            ->assertJsonPath('permissions', ['core.users.view']);
        $this->getJson(route('organisations.show', $b->id))->assertJsonPath('permissions', []);

        $access = app(OrganisationAccess::class);
        $this->assertTrue($access->requirePermission($actor, $a->id, 'core.users.view')->allows('core.users.view'));

        try {
            $access->requirePermission($actor, $b->id, 'core.users.view');
            $this->fail('A grant must not authorize B.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_role_revocation_is_current_and_role_names_or_wildcards_do_not_bypass_permissions(): void
    {
        $actor = User::factory()->create();
        $organisation = $this->organisation('A');
        $membership = $this->join($actor, $organisation);
        $role = $this->grant($membership, ['core.users.view']);
        $access = app(OrganisationAccess::class);
        $this->assertTrue($access->resolve($actor, $organisation->id)->allows('core.users.view'));

        $role->update(['status' => 'revoked']);
        $this->assertFalse($access->resolve($actor, $organisation->id)->allows('core.users.view'));
        $this->grant($membership, ['*'])->update(['name' => 'super_admin']);
        $this->assertFalse($access->resolve($actor, $organisation->id)->allows('core.users.view'));

        $this->expectException(HttpException::class);
        $access->requirePermission($actor, $organisation->id, 'core.users.view');
    }

    public function test_query_and_header_cannot_smuggle_another_tenant_into_a_route(): void
    {
        $actor = User::factory()->create();
        $a = $this->organisation('A');
        $b = $this->organisation('B hidden');
        $this->join($actor, $a);

        $this->actingAs($actor)->withHeader('X-Organisation-Id', $b->id)
            ->getJson(route('organisations.show', $a->id).'?organisation_id='.$b->id)
            ->assertOk()->assertJsonPath('organisation.id', $a->id)->assertDontSee($b->name);
        $this->getJson(route('organisations.show', $b->id).'?organisation_id='.$a->id)->assertNotFound();
    }

    public function test_composite_relation_rejects_role_from_a_different_organisation(): void
    {
        $actor = User::factory()->create();
        $a = $this->organisation('A');
        $b = $this->organisation('B');
        $membership = $this->join($actor, $a);
        $role = OrganisationRole::query()->create(['organisation_id' => $b->id, 'name' => 'Foreign role']);

        $this->expectException(QueryException::class);
        DB::table('membership_roles')->insert([
            'organisation_id' => $a->id, 'membership_id' => $membership->id, 'role_id' => $role->id,
        ]);
    }

    public function test_composite_relation_rejects_membership_from_a_different_organisation(): void
    {
        $actor = User::factory()->create();
        $a = $this->organisation('A');
        $b = $this->organisation('B');
        $membership = $this->join($actor, $b);
        $role = OrganisationRole::query()->create(['organisation_id' => $a->id, 'name' => 'Local role']);

        $this->expectException(QueryException::class);
        DB::table('membership_roles')->insert([
            'organisation_id' => $a->id, 'membership_id' => $membership->id, 'role_id' => $role->id,
        ]);
    }

    public function test_permission_grant_cannot_reference_a_foreign_role(): void
    {
        $a = $this->organisation('A');
        $b = $this->organisation('B');
        $role = OrganisationRole::query()->create(['organisation_id' => $b->id, 'name' => 'Foreign role']);

        $this->expectException(QueryException::class);
        DB::table('role_permissions')->insert([
            'organisation_id' => $a->id, 'role_id' => $role->id, 'permission' => 'core.organisation.manage',
        ]);
    }

    public function test_a_user_cannot_have_duplicate_memberships_in_one_organisation(): void
    {
        $actor = User::factory()->create();
        $organisation = $this->organisation('A');
        $this->join($actor, $organisation);

        $this->expectException(QueryException::class);
        $this->join($actor, $organisation);
    }

    private function organisation(string $name, string $status = 'active'): Organisation
    {
        return Organisation::query()->create(['name' => $name, 'status' => $status]);
    }

    private function join(User $actor, Organisation $organisation, string $status = 'active'): Membership
    {
        return Membership::query()->create([
            'organisation_id' => $organisation->id, 'user_id' => $actor->id, 'status' => $status,
        ]);
    }

    /** @param list<string> $permissions */
    private function grant(Membership $membership, array $permissions): OrganisationRole
    {
        $role = OrganisationRole::query()->create([
            'organisation_id' => $membership->organisation_id, 'name' => 'Synthetic '.Str::uuid(),
        ]);
        DB::table('membership_roles')->insert([
            'organisation_id' => $membership->organisation_id, 'membership_id' => $membership->id, 'role_id' => $role->id,
        ]);
        foreach ($permissions as $permission) {
            DB::table('role_permissions')->insert([
                'organisation_id' => $membership->organisation_id, 'role_id' => $role->id, 'permission' => $permission,
            ]);
        }

        return $role;
    }
}
