<?php

namespace Tests\Feature;

use App\Contacts\CatalogProfiles;
use App\Identity\Access\OriginalOwnerBootstrap;
use App\Models\CoreAccessToken;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use App\Security\AccessAudit;
use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use RuntimeException;
use Tests\TestCase;

final class AccessAuditTest extends TestCase
{
    use RefreshDatabase;

    private string $tenant;
    private string $other;
    private User $actor;
    private Membership $member;
    private int $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['access_audit.enabled' => true, 'app.debug' => false]);
        $this->freezeSecond();
        app(CentralPermissionRegistry::class)->synchronize();
        $this->tenant = Organisation::query()->create(['name' => 'Synthetic tenant A'])->id;
        $this->other = Organisation::query()->create(['name' => 'Synthetic tenant B'])->id;
        $this->actor = User::factory()->withTwoFactor()->create()->refresh();
        $this->member = Membership::query()->create([
            'user_id' => $this->actor->id, 'organisation_id' => $this->tenant, 'status' => 'active',
        ]);
        $this->role = $this->assign($this->tenant, $this->member->id, 'Tenant SuperAdmin');
        $this->grant('core.audit.view');
        $this->actingAs($this->actor);
    }

    private function assign(string $tenant, int $member, string $name): int
    {
        $role = DB::table('organisation_roles')->insertGetId([
            'organisation_id' => $tenant, 'public_id' => (string) Str::uuid7(), 'name' => $name, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('membership_roles')->insert(['organisation_id' => $tenant, 'membership_id' => $member, 'role_id' => $role]);

        return $role;
    }

    private function grant(string $permission): void
    {
        DB::table('role_permissions')->insert([
            'organisation_id' => $this->tenant, 'role_id' => $this->role, 'permission' => $permission, 'effect' => 'ALLOW',
        ]);
    }

    private function proveAdmin(): void
    {
        $contact = DB::table('contacts')->insertGetId([
            'organisation_id' => $this->tenant, 'public_id' => (string) Str::uuid7(),
            'first_name' => 'Synthetic', 'last_name' => 'Fixture',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(CatalogProfiles::class)->initializePerson($this->tenant, $contact);
        DB::table('contact_account_links')->insert([
            'organisation_id' => $this->tenant, 'user_id' => $this->actor->id, 'contact_id' => $contact,
            'status' => 'active', 'source' => 'fixture', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('memberships')->where('id', $this->member->id)->update(['contact_id' => $contact]);
        $role = DB::table('organisation_roles')->where('id', $this->role);
        $role->update(['type' => 'system', 'system_type' => 'tenant_super_admin', 'is_protected' => true]);
        DB::table('identity_access_receipts')->insert([
            'organisation_id' => $this->tenant, 'actor_id' => $this->actor->id, 'operation' => OriginalOwnerBootstrap::CONSUMED,
            'key_hash' => hash('sha256', 'fixture'), 'payload_hash' => hash('sha256', 'fixture-payload'),
            'resource_public_id' => $role->value('public_id'), 'result_version' => 1, 'created_at' => now(),
        ]);
    }

    private function mfa(): void
    {
        $this->withSession([PrivilegedMfa::SESSION_KEY => [
            'user_id' => $this->actor->id, 'configuration' => app(PrivilegedMfa::class)->configuration($this->actor),
            'verified_at' => now()->timestamp,
        ]]);
    }

    private function url(?string $tenant = null): string
    {
        return '/organisations/'.($tenant ?? $this->tenant).'/audit';
    }

    private function mutation(?string $tenant = null): string
    {
        $context = new ExecutionContext($this->actor->id, $tenant ?? $this->tenant, (string) Str::uuid7());
        DB::transaction(fn () => app(MutationRecorder::class)->record($context, 'notes.pages.save',
            (string) Str::uuid7(), 2, ['draft', 'untrusted_free_text']));
        $event = DB::table('mutation_audit')->where('request_id', $context->requestId)->sole();
        $this->assertSame(['draft'], json_decode($event->changed_fields, true));

        return $event->id;
    }

    public function test_a_grant_and_a_matching_role_name_do_not_open_either_route(): void
    {
        $this->mfa();
        $this->get($this->url())->assertForbidden();
        $this->postJson($this->url())->assertForbidden()->assertJsonMissingPath('data');
        $this->assertDatabaseHas('access_audit', [
            'organisation_id' => $this->tenant, 'actor_id' => $this->actor->id,
            'operation' => 'audit.review', 'outcome' => 'denied',
        ]);
        $this->assertDatabaseCount('membership_roles', 1);
        $this->assertDatabaseCount('identity_access_receipts', 0);
        $this->assertDatabaseCount('mutation_audit', 0);
    }

    public function test_proven_tenant_admin_needs_current_mfa_for_the_post_and_role_checks_repeat_after_revocation(): void
    {
        $this->proveAdmin();
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('organisation-audit')->where('organisation.id', $this->tenant)->missing('events')->missing('data'));
        $this->postJson($this->url())->assertForbidden()->assertJsonPath('code', 'recent_mfa_required');
        $this->mfa();
        $this->postJson($this->url())->assertOk()->assertJsonPath('page_size', 6);
        $this->travel(15)->minutes();
        $this->postJson($this->url())->assertForbidden()->assertJsonPath('code', 'recent_mfa_required');
        $this->mfa();
        DB::table('role_permissions')->where('role_id', $this->role)->update(['effect' => 'DENY']);
        $this->postJson($this->url())->assertForbidden();
        DB::table('role_permissions')->where('role_id', $this->role)->update(['effect' => 'ALLOW']);
        DB::table('identity_access_receipts')->where('organisation_id', $this->tenant)->delete();
        $this->get($this->url())->assertForbidden();
        $this->postJson($this->url())->assertForbidden();
    }

    public function test_an_admin_in_one_tenant_cannot_use_an_ordinary_grant_in_another_tenant(): void
    {
        $this->proveAdmin();
        $this->mfa();
        $other = Membership::query()->create(['user_id' => $this->actor->id, 'organisation_id' => $this->other, 'status' => 'active']);
        $role = $this->assign($this->other, $other->id, 'Admin');
        DB::table('role_permissions')->insert(['organisation_id' => $this->other, 'role_id' => $role, 'permission' => 'core.audit.view', 'effect' => 'ALLOW']);
        $this->get($this->url($this->other))->assertForbidden();
        $this->postJson($this->url($this->other))->assertForbidden();
        $this->postJson($this->url())->assertOk()->assertJsonPath('total', 0);
        $this->withToken('synthetic')->postJson($this->url())->assertNotFound();
    }

    public function test_scoped_pagination_and_detail_have_their_own_log_and_never_serialize_raw_identifiers(): void
    {
        $this->proveAdmin();
        $this->mfa();
        $otherId = $this->mutation($this->other);
        for ($i = 1; $i <= 7; $i++) {
            $id = $this->mutation();
        }
        $this->travel(2)->seconds();
        $list = $this->postJson($this->url())->assertOk()->assertJsonPath('total', 7)->assertJsonCount(6, 'data')
            ->assertJsonMissingPath('data.0.actor_id')->assertJsonMissingPath('data.0.request_id')
            ->assertJsonMissingPath('data.0.member')->assertJsonMissingPath('data.0.object_tag');
        $this->assertStringContainsString('no-store', $list->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($otherId, $list->getContent());
        $this->assertStringNotContainsString($this->actor->email, $list->getContent());
        $this->postJson($this->url(), ['page' => 2, 'snapshot' => $list->json('snapshot')])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('total', 7);
        $this->postJson($this->url(), ['event' => $id])->assertOk()->assertJsonPath('event.member', null)
            ->assertJsonPath('event.version', 2)->assertJsonMissingPath('event.actor_id');
        $this->assertSame(1, DB::table('access_audit')->where('operation', 'audit.detail')->count());
        $this->grant('core.users.view');
        $this->postJson($this->url(), ['event' => $id])->assertOk()->assertJsonPath('event.member', $this->member->public_id);
        $this->postJson($this->url(), ['event' => $otherId])->assertNotFound();
        $this->postJson($this->url(), ['snapshot' => $otherId])->assertNotFound();
        $this->postJson($this->url(), ['kind' => 'mutation', 'outcome' => 'committed',
            'actor' => $list->json('data.0.actor'), 'operation' => 'notes.pages.save',
            'from' => now('UTC')->toDateString(), 'until' => now('UTC')->toDateString(),
        ])->assertOk()->assertJsonPath('total', 7);
        $this->postJson($this->url(), ['organisation' => $this->other])->assertUnprocessable();
        $this->postJson($this->url().'?actor=private')->assertUnprocessable();
        $this->postJson($this->url(), ['export' => true])->assertUnprocessable();
        $this->assertNotSame(AccessAudit::tag($this->other, 'actor', (string) $this->actor->id), $list->json('data.0.actor'));
        $this->assertStringNotContainsString('untrusted_free_text', DB::table('access_audit')->get()->toJson());
        DB::table('memberships')->where('id', $this->member->id)->update(['status' => 'suspended']);
        $this->postJson($this->url(), ['event' => $id])->assertNotFound();
    }

    public function test_denials_are_bounded_and_unverified_organisations_are_never_attributed_to_the_claimed_tenant(): void
    {
        $base = '/organisations/'.$this->other.'/permissions';
        $this->getJson($base)->assertNotFound();
        $this->getJson($base)->assertNotFound();
        $this->getJson('/api/v1'.$base)->assertUnauthorized();
        $this->assertDatabaseCount('access_audit', 2);
        $this->assertDatabaseHas('access_audit', ['channel' => 'web', 'occurrences' => 2, 'organisation_id' => null, 'outcome' => 'unavailable']);
        $this->assertDatabaseHas('access_audit', ['channel' => 'api', 'actor_id' => null, 'organisation_id' => null, 'outcome' => 'denied']);
        $this->assertStringNotContainsString($this->other, DB::table('access_audit')->get()->toJson());
        $this->assertDatabaseCount('mutation_audit', 0);
    }

    public function test_scoped_api_response_uses_the_authorized_client_and_no_secrets_or_search_text(): void
    {
        $this->grant('core.permissions.view');
        $client = (string) Str::uuid7();
        $access = ['core.permissions.view'];
        DB::table('api_clients')->insert([
            'id' => $client, 'organisation_id' => $this->tenant, 'user_id' => $this->actor->id, 'name' => 'Synthetic',
            'status' => 'active', 'permissions' => json_encode($access, JSON_THROW_ON_ERROR),
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $plain = Str::random(40);
        $token = new CoreAccessToken;
        $token->forceFill([
            'tokenable_type' => $this->actor->getMorphClass(), 'tokenable_id' => $this->actor->id,
            'name' => 'Synthetic', 'token' => hash('sha256', $plain), 'abilities' => $access,
            'expires_at' => now()->addHour(), 'organisation_id' => $this->tenant, 'api_client_id' => $client,
        ])->save();
        $this->withToken($token->id.'|'.$plain);
        $this->getJson('/api/v1/organisations/'.$this->tenant.'/permissions?search=SensitiveFixture')->assertOk();
        $this->assertDatabaseHas('access_audit', [
            'kind' => 'read', 'channel' => 'api', 'outcome' => 'released',
            'client_tag' => AccessAudit::tag($this->tenant, 'client', $client),
        ]);
        $body = DB::table('access_audit')->get()->toJson();
        foreach ([$plain, $client, 'SensitiveFixture', $this->actor->email] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
    }

    public function test_mandatory_evidence_rolls_back_with_mutations_and_failure_withholds_sensitive_reads(): void
    {
        try {
            DB::transaction(function (): void {
                $this->mutation();
                throw new RuntimeException('fixture_rollback');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('fixture_rollback', $error->getMessage());
        }
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseCount('access_audit', 0);
        $this->proveAdmin();
        $this->mfa();
        $this->grant('core.permissions.view');
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_starts_with(strtolower($sql), 'insert') && str_contains($sql, 'access_audit')) {
                throw new RuntimeException('SyntheticQueryFailure');
            }
        });
        $this->postJson($this->url())->assertStatus(503)->assertJsonMissingPath('data')->assertDontSee('SyntheticQueryFailure');
        $this->getJson('/organisations/'.$this->tenant.'/permissions')->assertStatus(503)->assertJsonMissingPath('permissions');
        $this->getJson('/organisations/'.$this->other.'/permissions')->assertNotFound();
        try {
            $this->mutation();
            $this->fail('A mutation without required audit evidence succeeded.');
        } catch (RuntimeException $error) {
            $this->assertSame('KAMPILO_ACCESS_AUDIT_UNAVAILABLE', $error->getMessage());
        }
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseCount('access_audit', 0);
    }

    public function test_pruning_requires_approval_and_respects_the_cutoff_and_a_bounded_incident_hold(): void
    {
        $expired = $this->mutation();
        $held = $this->mutation();
        $edge = $this->mutation();
        foreach (['mutation_audit', 'access_audit'] as $table) {
            DB::table($table)->whereIn('id', [$expired, $held])->update(['created_at' => now('UTC')->subDays(91)]);
            DB::table($table)->where('id', $edge)->update(['created_at' => now('UTC')->subDays(90)]);
        }
        config(['access_audit.retention_days' => null, 'access_audit.prune_approved' => false]);
        $this->artisan('security:prune-audit')->assertExitCode(1);
        config(['access_audit.retention_days' => 90]);
        $this->artisan('security:prune-audit')->assertExitCode(1);
        $this->artisan('security:prune-audit --dry-run')->expectsOutputToContain('mutations=2 access=2 more=0')->assertExitCode(0);
        $this->assertDatabaseCount('mutation_audit', 3);
        $this->assertDatabaseCount('access_audit', 3);
        config(['access_audit.prune_approved' => true, 'access_audit.hold_ids' => $held, 'access_audit.hold_until' => now()->addHour()->timestamp]);
        $this->artisan('security:prune-audit')->expectsOutputToContain('mutations=1 access=1 more=0')->assertExitCode(0);
        foreach (['mutation_audit', 'access_audit'] as $table) {
            $this->assertDatabaseMissing($table, ['id' => $expired]);
            $this->assertDatabaseHas($table, ['id' => $held]);
            $this->assertDatabaseHas($table, ['id' => $edge]);
        }
        $this->assertDatabaseHas('access_audit', ['channel' => 'job', 'operation' => 'audit.prune', 'organisation_id' => null]);
        $this->travel(2)->hours();
        $this->artisan('security:prune-audit')->assertExitCode(0);
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseMissing('access_audit', ['id' => $held]);
    }
}
