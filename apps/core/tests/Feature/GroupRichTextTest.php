<?php

namespace Tests\Feature;

use App\Identity\Access\AccessManagement;
use App\Identity\Access\GroupRichText;
use App\Models\CoreAccessToken;
use App\Models\Organisation;
use App\Models\User;
use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\RichText\RichTextDocument;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GroupRichTextTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    private Organisation $other;

    private User $actor;

    private string $group;

    private string $membership;

    private const PERMISSIONS = ['core.groups.view', 'core.groups.create', 'core.groups.edit'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->organisation = Organisation::query()->create(['name' => 'Rich text A']);
        $this->other = Organisation::query()->create(['name' => 'Rich text B']);
        $this->actor = User::factory()->create(['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()]);
        $this->membership = (string) Str::uuid();
        $membershipId = DB::table('memberships')->insertGetId(['organisation_id' => $this->organisation->id, 'public_id' => $this->membership, 'user_id' => $this->actor->id, 'status' => 'active', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->group = $this->role($this->organisation);
        $roleId = DB::table('organisation_roles')->where('public_id', $this->group)->value('id');
        DB::table('membership_roles')->insert(['organisation_id' => $this->organisation->id, 'membership_id' => $membershipId, 'role_id' => $roleId]);
        app(CentralPermissionRegistry::class)->synchronize();
        foreach (self::PERMISSIONS as $permission) {
            DB::table('role_permissions')->insert(['organisation_id' => $this->organisation->id, 'role_id' => $roleId, 'permission' => $permission, 'effect' => 'ALLOW']);
        }
    }

    private function role(Organisation $organisation): string
    {
        $id = (string) Str::uuid();
        DB::table('organisation_roles')->insert(['organisation_id' => $organisation->id, 'public_id' => $id, 'name' => 'Group', 'description' => 'Legacy plain contract', 'type' => 'custom', 'status' => 'active', 'is_protected' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function context(): ExecutionContext
    {
        return new ExecutionContext($this->actor->id, $this->organisation->id, (string) Str::uuid());
    }

    private function input(int $version = 1): array
    {
        return ['name' => 'Group', 'description' => 'Legacy plain contract', 'descriptionRichText' => RichTextDocument::fromPlainText("Privé résumé\n第二行", 'standard')->toEnvelope(), 'version' => $version, 'idempotencyKey' => (string) Str::uuid()];
    }

    private function bearer(): void
    {
        $client = (string) Str::uuid();
        DB::table('api_clients')->insert(['id' => $client, 'organisation_id' => $this->organisation->id, 'user_id' => $this->actor->id, 'name' => 'Rich text tests', 'status' => 'active', 'permissions' => json_encode(self::PERMISSIONS), 'expires_at' => now()->addHour(), 'mfa_verified_until' => now()->addMinutes(10), 'mfa_configuration_digest' => app(PrivilegedMfa::class)->configuration($this->actor), 'created_at' => now(), 'updated_at' => now()]);
        $plain = Str::random(40);
        $token = new CoreAccessToken;
        $token->forceFill(['tokenable_type' => $this->actor->getMorphClass(), 'tokenable_id' => $this->actor->id, 'name' => 'Rich text tests', 'token' => hash('sha256', $plain), 'abilities' => self::PERMISSIONS, 'expires_at' => now()->addHour(), 'organisation_id' => $this->organisation->id, 'api_client_id' => $client])->save();
        $this->withToken($token->id.'|'.$plain);
    }

    public function test_real_api_roundtrip_has_opt_in_projection_etag_idempotency_and_metadata_only_audit(): void
    {
        $this->bearer();
        $base = '/api/v1/organisations/'.$this->organisation->id.'/groups';
        $input = $this->input();
        $input['name'] = 'Created rich group';
        unset($input['version']);
        $created = $this->postJson($base, $input)->assertCreated()->json('data');
        $this->postJson($base, $input)->assertCreated()->assertJsonPath('data', $created);
        $this->assertSame(1, DB::table('mutation_audit')->where('resource_id', $created['id'])->count());
        $this->getJson($base.'/'.$created['id'])->assertOk()->assertJsonMissingPath('group.descriptionRichText')->assertJsonPath('group.description', 'Legacy plain contract');
        $this->getJson($base.'/'.$created['id'].'?includeRichText=1')->assertOk()->assertHeader('ETag', '"1"')->assertJsonPath('group.descriptionRichText', $input['descriptionRichText'])->assertJsonPath('group.descriptionRichTextText', "Privé résumé\n第二行");
        $list = $this->getJson($base.'?includeRichText=1')->assertOk()->json('groups');
        $this->assertSame($input['descriptionRichText'], collect($list)->firstWhere('id', $created['id'])['descriptionRichText']);
        $audit = DB::table('mutation_audit')->where('resource_id', $created['id'])->sole();
        $this->assertSame(['name', 'description', 'description_rich_text'], json_decode($audit->changed_fields, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Privé', json_encode($audit, JSON_THROW_ON_ERROR));
        $patch = $this->input();
        $patch['name'] = 'Created rich group';
        $this->patchJson($base.'/'.$created['id'], $patch)->assertStatus(428);
        $this->withHeader('If-Match', '"1"')->patchJson($base.'/'.$created['id'], $patch)->assertOk()->assertJsonPath('data.version', 2);
        $this->withHeader('If-Match', '"1"')->patchJson($base.'/'.$created['id'], [...$patch, 'idempotencyKey' => (string) Str::uuid()])->assertStatus(412);
    }

    public function test_legacy_update_preserves_rich_content_omission_and_explicit_null_clears_only_rich_content(): void
    {
        $service = app(AccessManagement::class);
        $service->mutate($this->context(), 'groups.update', $this->group, $this->input());
        $legacy = ['name' => 'Legacy update', 'description' => 'Still plain', 'version' => 2, 'idempotencyKey' => (string) Str::uuid()];
        $service->mutate($this->context(), 'groups.update', $this->group, $legacy);
        $projected = $service->groupDetail($this->context(), $this->group, false, true)['group'];
        $this->assertSame("Privé résumé\n第二行", $projected['descriptionRichTextText']);
        $this->assertSame('Still plain', $projected['description']);
        $service->mutate($this->context(), 'groups.update', $this->group, [...$legacy, 'descriptionRichText' => null, 'version' => 3, 'idempotencyKey' => (string) Str::uuid()]);
        $this->assertDatabaseHas('organisation_roles', ['public_id' => $this->group, 'description' => 'Still plain', 'description_rich_text' => null, 'description_rich_text_text' => null, 'description_rich_text_schema_version' => null]);
    }

    public function test_api_tenant_membership_permission_deny_and_protected_group_checks_apply_to_rich_content(): void
    {
        $this->bearer();
        $base = '/api/v1/organisations/'.$this->organisation->id.'/groups/';
        $foreign = $this->role($this->other);
        $this->withHeader('If-Match', '"1"')->patchJson($base.$foreign, $this->input())->assertNotFound();
        $this->getJson($base.$foreign.'?includeRichText=1')->assertNotFound();
        $this->getJson('/api/v1/organisations/'.$this->other->id.'/groups?includeRichText=1')->assertUnauthorized();
        DB::table('organisation_roles')->where('public_id', $this->group)->update(['is_protected' => true]);
        $this->patchJson($base.$this->group, $this->input())->assertForbidden();
        DB::table('organisation_roles')->where('public_id', $this->group)->update(['is_protected' => false]);
        $roleId = DB::table('organisation_roles')->where('public_id', $this->group)->value('id');
        DB::table('role_permissions')->where('role_id', $roleId)->where('permission', 'core.groups.edit')->update(['effect' => 'DENY']);
        $this->patchJson($base.$this->group, $this->input())->assertForbidden();
        $this->assertDatabaseMissing('organisation_roles', ['public_id' => $this->group, 'version' => 2]);
        DB::table('memberships')->where('public_id', $this->membership)->update(['status' => 'suspended']);
        $this->getJson($base.$this->group.'?includeRichText=1')->assertNotFound();
    }

    public function test_api_rejects_xss_unknown_fields_versions_and_incompatible_plain_payloads_without_writes(): void
    {
        $this->bearer();
        $base = '/api/v1/organisations/'.$this->organisation->id.'/groups';
        foreach ([
            ['content' => ['type' => 'doc', 'content' => [['type' => 'script', 'text' => 'private-sensitive-value']]], 'schemaVersion' => 1],
            ['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'X', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]]]]]], 'schemaVersion' => 1],
            ['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]], 'schemaVersion' => 2],
            ['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]], 'schemaVersion' => 1, 'profile' => 'advanced'],
        ] as $rich) {
            $input = $this->input();
            unset($input['version']);
            $response = $this->postJson($base, [...$input, 'descriptionRichText' => $rich])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
            $this->assertStringNotContainsString('private-sensitive-value', $response->getContent());
        }
        $input = $this->input();
        unset($input['version']);
        $this->postJson($base, [...$input, 'description' => $input['descriptionRichText']])->assertUnprocessable();
        $this->assertDatabaseCount('identity_access_receipts', 0);
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->getJson($base.'?includeRichText=unexpected')->assertUnprocessable();
        $this->getJson('/api/v1/organisations/'.$this->organisation->id.'/employees?includeRichText=1')->assertUnprocessable();
    }

    public function test_web_validation_and_readonly_projection_share_application_operations(): void
    {
        $this->actingAs($this->actor)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $this->actor->id, 'configuration' => app(PrivilegedMfa::class)->configuration($this->actor), 'verified_at' => now()->timestamp]]);
        $base = '/organisations/'.$this->organisation->id.'/groups/'.$this->group;
        $this->patchJson($base, [...$this->input(), 'descriptionRichText' => ['content' => [], 'schemaVersion' => 1]])->assertUnprocessable()->assertJsonValidationErrors('descriptionRichText');
        $this->patchJson($base, $this->input())->assertRedirect();
        $this->get($base)->assertInertia(fn ($page) => $page->where('group.descriptionRichTextText', "Privé résumé\n第二行"));
    }

    public function test_derived_columns_are_recomputed_and_invalid_stored_content_fails_closed(): void
    {
        app(AccessManagement::class)->mutate($this->context(), 'groups.update', $this->group, $this->input());
        DB::table('organisation_roles')->where('public_id', $this->group)->update(['description_rich_text_text' => 'untrusted stale text']);
        $row = DB::table('organisation_roles')->where('public_id', $this->group)->sole();
        $this->assertSame("Privé résumé\n第二行", GroupRichText::project($row)['descriptionRichTextText']);
        DB::table('organisation_roles')->where('public_id', $this->group)->update(['description_rich_text' => json_encode(['type' => 'script'])]);
        $this->bearer();
        $this->getJson('/api/v1/organisations/'.$this->organisation->id.'/groups/'.$this->group.'?includeRichText=1')->assertStatus(409);
    }

    public function test_migration_is_repeatable_and_refuses_lossy_rollback(): void
    {
        $migration = require database_path('migrations/2026_10_12_120000_add_group_rich_text.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('organisation_roles', 'description_rich_text'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('organisation_roles', 'description_rich_text'));
        $migration->up();
        app(AccessManagement::class)->mutate($this->context(), 'groups.update', $this->group, $this->input());
        $this->expectExceptionMessage('RICH_TEXT_ROLLBACK_REQUIRES_DATA_PRESERVATION');
        $migration->down();
    }

    public function test_http_preserves_whitespace_in_text_nodes_and_requires_current_mfa(): void
    {
        $this->bearer();
        $base = '/api/v1/organisations/'.$this->organisation->id.'/groups/'.$this->group;
        $input = $this->input();
        $input['descriptionRichText'] = RichTextDocument::fromPlainText("  begin  \n\t ", 'standard')->toEnvelope();
        $this->withHeader('If-Match', '"1"')->patchJson($base, $input)->assertOk();
        $this->getJson($base.'?includeRichText=1')->assertOk()->assertJsonPath('group.descriptionRichTextText', "  begin  \n\t ");
        DB::table('api_clients')->update(['mfa_verified_until' => now()->subMinute()]);
        $this->withHeader('If-Match', '"2"')->patchJson($base, $this->input(2))->assertForbidden();
        $this->assertDatabaseHas('organisation_roles', ['public_id' => $this->group, 'version' => 2]);
    }

    public function test_database_write_errors_never_report_rich_text_sql_bindings_and_roll_back_fully(): void
    {
        Log::spy();
        $input = $this->input();
        unset($input['version']);
        $input['descriptionRichText'] = RichTextDocument::fromPlainText('private-database-failure-marker', 'standard')->toEnvelope();
        try {
            app(AccessManagement::class)->mutate($this->context(), 'groups.create', null, $input);
            $this->fail('Duplicate group name must fail');
        } catch (HttpException $error) {
            $this->assertSame(500, $error->getStatusCode());
            $this->assertSame('rich_text_storage_failed', $error->getMessage());
            $this->assertNull($error->getPrevious());
            $this->assertStringNotContainsString('private-database-failure-marker', (string) $error);
            app(ExceptionHandler::class)->report($error);
        }
        $this->bearer();
        $response = $this->postJson('/api/v1/organisations/'.$this->organisation->id.'/groups', $input)->assertStatus(500)->assertJsonPath('code', 'service_error');
        $this->assertStringNotContainsString('private-database-failure-marker', $response->getContent());
        Log::shouldHaveReceived('error')->with('rich_text.storage_failed', ['resource' => 'core.group.description', 'operation' => 'groups.create', 'category' => 'database_write_failed'])->twice();
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseCount('identity_access_receipts', 0);
        $this->assertDatabaseCount('organisation_roles', 1);
    }

    public function test_real_api_rich_patch_storage_failure_preserves_content_version_and_redacts_sql(): void
    {
        $oldRich = RichTextDocument::fromPlainText("  old-private-rich-marker é\n第二行  ", 'standard')->toEnvelope();
        DB::table('organisation_roles')->where('public_id', $this->group)->update([
            'description' => 'old-private-plain-marker',
            ...GroupRichText::values(['descriptionRichText' => $oldRich]),
            'version' => 7,
            'created_at' => '2026-10-01 12:34:56',
            'updated_at' => '2026-10-09 07:08:09',
        ]);
        $duplicate = (string) Str::uuid();
        DB::table('organisation_roles')->insert([
            'organisation_id' => $this->organisation->id, 'public_id' => $duplicate, 'name' => 'Reserved duplicate group',
            'description' => 'Unchanged duplicate group', 'type' => 'custom', 'status' => 'active',
            'is_protected' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $before = (array) DB::table('organisation_roles')->where('public_id', $this->group)->sole();
        $duplicateBefore = (array) DB::table('organisation_roles')->where('public_id', $duplicate)->sole();
        $input = $this->input(7);
        $input['name'] = 'Reserved duplicate group';
        $input['description'] = 'new-private-plain-marker';
        $input['descriptionRichText'] = RichTextDocument::fromPlainText('new-private-rich-marker', 'standard')->toEnvelope();
        Log::spy();

        try {
            app(AccessManagement::class)->mutate($this->context(), 'groups.update', $this->group, $input);
            $this->fail('Duplicate group name must fail');
        } catch (HttpException $error) {
            $this->assertSame(500, $error->getStatusCode());
            $this->assertSame('rich_text_storage_failed', $error->getMessage());
            $this->assertNull($error->getPrevious());
            foreach (['new-private-rich-marker', 'new-private-plain-marker', 'SQLSTATE', 'organisation_roles'] as $private) {
                $this->assertStringNotContainsString($private, (string) $error);
            }
            app(ExceptionHandler::class)->report($error);
        }

        $this->bearer();
        $base = '/api/v1/organisations/'.$this->organisation->id.'/groups/'.$this->group;
        $response = $this->withHeader('If-Match', '"7"')->patchJson($base, $input)
            ->assertStatus(500)->assertJsonPath('code', 'service_error');
        foreach (['old-private-rich-marker', 'old-private-plain-marker', 'new-private-rich-marker', 'new-private-plain-marker', 'SQLSTATE', 'organisation_roles', 'description_rich_text'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        Log::shouldHaveReceived('error')->with('rich_text.storage_failed', [
            'resource' => 'core.group.description', 'operation' => 'groups.update', 'category' => 'database_write_failed',
        ])->twice();
        $this->assertSame($before, (array) DB::table('organisation_roles')->where('public_id', $this->group)->sole());
        $this->assertSame($duplicateBefore, (array) DB::table('organisation_roles')->where('public_id', $duplicate)->sole());
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseCount('identity_access_receipts', 0);
        $this->getJson($base.'?includeRichText=1')->assertOk()->assertHeader('ETag', '"7"')
            ->assertJsonPath('group.version', 7)->assertJsonPath('group.description', 'old-private-plain-marker')
            ->assertJsonPath('group.descriptionRichText', $oldRich)
            ->assertJsonPath('group.descriptionRichTextText', "  old-private-rich-marker é\n第二行  ");
    }

    public function test_web_group_index_omits_large_rich_documents_and_detail_includes_them(): void
    {
        app(AccessManagement::class)->mutate($this->context(), 'groups.update', $this->group, $this->input());
        $this->actingAs($this->actor);
        $selects = [];
        DB::listen(function (QueryExecuted $query) use (&$selects): void {
            if (str_contains($query->sql, 'organisation_roles') && str_contains($query->sql, 'limit 101')) {
                $selects[] = $query->sql;
            }
        });
        $base = '/organisations/'.$this->organisation->id.'/groups';
        $this->get($base)->assertInertia(fn ($page) => $page->has('groups', 1)->missing('groups.0.descriptionRichText')->missing('groups.0.descriptionRichTextText')->where('groups.0.description', 'Legacy plain contract'));
        $this->assertCount(1, $selects);
        $this->assertStringNotContainsString('*', $selects[0]);
        $this->assertStringNotContainsString('description_rich_text', $selects[0]);
        $this->get($base.'/'.$this->group)->assertInertia(fn ($page) => $page->where('group.descriptionRichTextText', "Privé résumé\n第二行"));
    }
}
