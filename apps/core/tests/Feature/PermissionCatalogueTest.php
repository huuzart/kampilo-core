<?php

namespace Tests\Feature;

use App\Models\CoreAccessToken;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use App\Security\CentralPermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Kampilo\Contracts\PermissionDefinition;
use Tests\TestCase;

final class PermissionCatalogueTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    private Organisation $other;

    private User $actor;

    private int $role;

    private string $rolePublicId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->organisation = Organisation::query()->create(['name' => 'Synthetic access A', 'status' => 'active']);
        $this->other = Organisation::query()->create(['name' => 'Synthetic access B', 'status' => 'active']);
        $this->actor = User::factory()->create();
        $member = Membership::query()->create(['user_id' => $this->actor->id, 'organisation_id' => $this->organisation->id, 'status' => 'active']);
        $this->rolePublicId = (string) Str::uuid7();
        $this->role = DB::table('organisation_roles')->insertGetId(['organisation_id' => $this->organisation->id, 'public_id' => $this->rolePublicId, 'name' => 'Synthetic own group', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('membership_roles')->insert(['organisation_id' => $this->organisation->id, 'membership_id' => $member->id, 'role_id' => $this->role]);
        app(CentralPermissionRegistry::class)->synchronize();
        $this->actingAs($this->actor);
    }

    private function grant(string $key, string $effect = 'ALLOW'): void
    {
        DB::table('role_permissions')->insert(['organisation_id' => $this->organisation->id, 'role_id' => $this->role, 'permission' => $key, 'effect' => $effect]);
    }

    private function url(string $suffix = ''): string
    {
        return '/organisations/'.$this->organisation->id.'/permissions'.$suffix;
    }

    /** @param list<string> $abilities */
    private function bearer(array $abilities): CoreAccessToken
    {
        $client = (string) Str::uuid7();
        DB::table('api_clients')->insert(['id' => $client, 'organisation_id' => $this->organisation->id, 'user_id' => $this->actor->id, 'name' => 'Synthetic access client', 'status' => 'active', 'permissions' => json_encode($abilities, JSON_THROW_ON_ERROR), 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $plain = Str::random(40);
        $token = new CoreAccessToken;
        $token->forceFill(['tokenable_type' => $this->actor->getMorphClass(), 'tokenable_id' => $this->actor->id, 'name' => 'Synthetic', 'token' => hash('sha256', $plain), 'abilities' => $abilities, 'expires_at' => now()->addHour(), 'organisation_id' => $this->organisation->id, 'api_client_id' => $client])->save();
        $this->withToken($token->id.'|'.$plain);

        return $token;
    }

    public function test_catalogue_requires_current_permission_and_creates_no_grants(): void
    {
        $this->getJson($this->url())->assertForbidden();
        $this->grant('core.permissions.view');
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('permission-catalogue')->has('permissions.data')->where('groupAssignmentsVisible', false));
        $response = $this->getJson($this->url())->assertOk()->assertJsonPath('groupsUrl', null)->assertJsonCount(0, 'groupOptions');
        foreach ($response->json('permissions.data') as $permission) {
            $this->assertSame([], $permission['groups']);
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('role_permissions', 1);
        $this->assertDatabaseCount('mutation_audit', 0);
        DB::table('role_permissions')->where('organisation_id', $this->organisation->id)->delete();
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_group_assignments_and_filters_are_scoped_before_any_names_or_counts(): void
    {
        $this->grant('core.permissions.view');
        $this->grant('core.groups.view');
        $this->grant('core.apps.read');
        $foreignId = (string) Str::uuid7();
        $foreignRole = DB::table('organisation_roles')->insertGetId(['organisation_id' => $this->other->id, 'public_id' => $foreignId, 'name' => 'Hidden other tenant group', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('role_permissions')->insert(['organisation_id' => $this->other->id, 'role_id' => $foreignRole, 'permission' => 'core.apps.read', 'effect' => 'ALLOW']);
        $response = $this->getJson($this->url('?search=Apps%20bekijken'))->assertOk()->assertJsonPath('permissions.total', 1);
        $response->assertJsonPath('permissions.data.0.groups.0.id', $this->rolePublicId)->assertJsonCount(1, 'permissions.data.0.groups');
        $this->assertStringNotContainsString('Hidden other tenant group', $response->getContent());
        $this->getJson($this->url('?groupId='.$foreignId))->assertNotFound();
        $this->getJson('/organisations/'.$this->other->id.'/permissions')->assertNotFound();
        $this->getJson($this->url('?groupId='.$this->rolePublicId))->assertOk()->assertJsonPath('permissions.total', 3);
    }

    public function test_groups_view_is_separate_and_cannot_be_bypassed_with_a_filter(): void
    {
        $this->grant('core.permissions.view');
        $this->getJson($this->url('?groupId='.$this->rolePublicId))->assertForbidden();
        $this->getJson($this->url('?actorId='.$this->actor->id))->assertUnprocessable();
        $this->getJson($this->url('?organisation='.$this->other->id))->assertUnprocessable();
        $this->getJson($this->url('?availability=anything'))->assertUnprocessable();
    }

    public function test_explicit_deny_is_explained_without_converting_off_into_a_deny(): void
    {
        $this->grant('core.permissions.view');
        $this->grant('core.groups.view');
        $this->grant('core.apps.manage', 'DENY');
        $denied = $this->getJson($this->url('?search=core.apps.manage'))->assertOk();
        $denied->assertJsonPath('permissions.data.0.groups.0.effect', 'DENY')->assertJsonPath('permissions.data.0.ownAllowed', false);
        $this->getJson($this->url('?search=core.apps.read'))->assertOk()->assertJsonCount(0, 'permissions.data.0.groups')->assertJsonPath('permissions.data.0.ownAllowed', false);
        $this->assertDatabaseCount('role_permissions', 3);
    }

    public function test_future_app_declarations_appear_without_core_code_changes_or_implicit_grants(): void
    {
        $this->grant('core.permissions.view');
        $registry = app(CentralPermissionRegistry::class);
        $definitions = [];
        for ($index = 0; $index < 32; $index++) {
            $definitions[] = new PermissionDefinition((string) Str::uuid7(), 'synthetic.catalogue', 'catalogue.records.read_'.$index, 'Synthetic records', 'Synthetic future function '.$index, 'Synthetic extension contract.', false, 'active', 1);
        }
        $registry->register('synthetic.catalogue', $definitions);
        $registry->synchronize();
        $first = $this->getJson($this->url('?appKey=synthetic.catalogue'))->assertOk()->assertJsonCount(25, 'permissions.data')->assertJsonPath('permissions.total', 32);
        $this->assertNotNull($first->json('permissions.nextCursor'));
        $second = $this->getJson($this->url('?appKey=synthetic.catalogue&cursor='.$first->json('permissions.nextCursor')))->assertOk()->assertJsonCount(7, 'permissions.data')->assertJsonPath('permissions.nextCursor', null);
        $this->assertSame([], array_intersect(array_column($first->json('permissions.data'), 'id'), array_column($second->json('permissions.data'), 'id')));
        foreach ([...$first->json('permissions.data'), ...$second->json('permissions.data')] as $permission) {
            $this->assertFalse($permission['available']);
            $this->assertFalse($permission['ownAllowed']);
        }
        $this->getJson($this->url('?appKey=synthetic.catalogue&availability=active'))->assertOk()->assertJsonCount(0, 'permissions.data');
        $this->getJson($this->url('?appKey=synthetic.catalogue&availability=unavailable'))->assertOk()->assertJsonPath('permissions.total', 32);
        $this->assertDatabaseCount('role_permissions', 1);
    }

    public function test_browser_and_bearer_share_the_projection_but_client_scope_still_applies(): void
    {
        $this->grant('core.permissions.view');
        $this->grant('core.groups.view');
        $web = $this->getJson($this->url())->assertOk()->json();
        $token = $this->bearer(['core.permissions.view', 'core.groups.view']);
        $this->getJson('/api/v1'.$this->url())->assertOk()->assertExactJson($web);
        $this->getJson('/api/v1/organisations/'.$this->other->id.'/permissions')->assertUnauthorized();
        $token->forceFill(['abilities' => ['core.permissions.view']])->save();
        $this->getJson('/api/v1'.$this->url())->assertOk()->assertJsonPath('groupAssignmentsVisible', false)->assertJsonCount(0, 'groupOptions');
        $token->forceFill(['abilities' => []])->save();
        $this->getJson('/api/v1'.$this->url())->assertForbidden();
    }

    public function test_core_account_descriptor_is_opt_in_for_legacy_api_and_never_lists_other_memberships(): void
    {
        $this->grant('core.users.view');
        $member = Membership::query()->where('organisation_id', $this->organisation->id)->where('user_id', $this->actor->id)->firstOrFail();
        DB::table('memberships')->where('id', $member->id)->update(['email' => 'synthetic-local-label@example.test']);
        Membership::query()->create(['user_id' => $this->actor->id, 'organisation_id' => $this->other->id, 'status' => 'active']);
        $base = '/organisations/'.$this->organisation->id.'/employees/'.$member->public_id;
        $this->get($base)->assertForbidden();
        $this->grant('core.contacts.view');
        // A legacy membership with no proven Contact is not silently backfilled by a bookmark.
        $this->get($base)->assertNotFound();
        $this->bearer(['core.users.view']);
        $this->getJson('/api/v1'.$base)->assertOk()->assertJsonMissingPath('account');
        $response = $this->getJson('/api/v1'.$base.'?includeAccount=1')->assertOk()->assertJsonPath('account.email', $this->actor->email)->assertJsonPath('employee.email', 'synthetic-local-label@example.test');
        $this->assertSame(['email', 'isOwnAccount', 'profileUrl'], array_keys($response->json('account')));
        $this->assertStringNotContainsString($this->other->id, $response->getContent());
        $this->getJson('/api/v1'.$base.'?includeAccount=1&userId='.$this->actor->id)->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $this->actor->id, 'email' => $this->actor->email]);
    }

    public function test_other_employee_account_descriptor_never_offers_self_account_editing(): void
    {
        $this->grant('core.users.view');
        $otherUser = User::factory()->create();
        $member = Membership::query()->create(['user_id' => $otherUser->id, 'organisation_id' => $this->organisation->id, 'status' => 'active']);
        $this->bearer(['core.users.view']);
        $this->getJson('/api/v1/organisations/'.$this->organisation->id.'/employees/'.$member->public_id.'?includeAccount=1')->assertOk()->assertJsonPath('account.email', $otherUser->email)->assertJsonPath('account.isOwnAccount', false)->assertJsonPath('account.profileUrl', null);
        $this->assertDatabaseCount('mutation_audit', 0);
    }
}
