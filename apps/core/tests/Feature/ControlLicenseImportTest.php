<?php

namespace Tests\Feature;

use App\Apps\InstalledApps;
use App\Contacts\OwnContactProfile;
use App\Licensing\EntitlementAccess;
use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Organisations\ProvisioningContext;
use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\Licensing\DocumentFailure;
use Kampilo\Contracts\MutationRecorder;
use Kampilo\Contracts\PermissionDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ControlLicenseImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $instance;

    private string $organisation;

    private string $license;

    private string $private;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false]);
        $this->admin = User::factory()->create(['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_recovery_codes' => encrypt(json_encode([Str::random(32)], JSON_THROW_ON_ERROR)), 'two_factor_confirmed_at' => now()]);
        $this->instance = (string) Str::uuid7();
        $this->organisation = (string) Str::uuid7();
        $this->license = (string) Str::uuid7();
        DB::table('system_installations')->where('id', 1)->update(['state' => 'installed', 'instance_id' => $this->instance, 'administrator_id' => $this->admin->id, 'installed_at' => now()]);
        $pair = sodium_crypto_sign_keypair();
        $this->private = tempnam(sys_get_temp_dir(), 'k2-key-');
        $this->public = tempnam(sys_get_temp_dir(), 'k2-pub-');
        file_put_contents($this->private, sodium_crypto_sign_secretkey($pair));
        file_put_contents($this->public, sodium_crypto_sign_publickey($pair));
        config(['control_licenses.key_id' => 'test-key', 'control_licenses.public_key_path' => $this->public]);
    }

    private function installFixture(string $name): void
    {
        $apps = new InstalledApps;
        try {
            $apps->load(new Application(base_path('tests/Fixtures/'.$name)));
        } finally {
            Container::setInstance($this->app);
        }
        $this->app->instance(InstalledApps::class, $apps);
    }

    protected function tearDown(): void
    {
        @unlink($this->private);
        @unlink($this->public);
        parent::tearDown();
    }

    private function context(): ProvisioningContext
    {
        return new ProvisioningContext($this->admin->id, (string) Str::uuid7(), app(PrivilegedMfa::class)->configuration($this->admin), now()->timestamp);
    }

    /** @return array<string,mixed> */
    private function doc(array $override = []): array
    {
        return array_replace(['document_type' => 'entitlement', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $this->organisation, 'license_id' => $this->license, 'revision' => 1, 'status' => 'active', 'apps' => ['kampilo.hello'], 'issued_at' => now()->timestamp, 'expires_at' => now()->addDay()->timestamp, 'grace_until' => now()->addDays(2)->timestamp], $override);
    }

    private function bundle(array $override = [], bool $provision = true, array $commandOverride = []): string
    {
        $command = array_replace(['document_type' => 'provision_organisation', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $this->organisation, 'organisation_name' => 'Synthetic Control company', 'command_id' => (string) Str::uuid7(), 'issued_at' => now()->timestamp, 'valid_until' => now()->addHour()->timestamp], $commandOverride);

        return json_encode(['entitlement' => \Tests\Support\SignedFixture::issue($this->doc($override), $this->private, 'test-key'), 'provisioning' => $provision ? \Tests\Support\SignedFixture::issue($command, $this->private, 'test-key') : null], JSON_THROW_ON_ERROR);
    }

    private function apply(string $bundle, bool $approved = true): array
    {
        return app(VerifiedLicenses::class)->import($this->context(), $bundle, $approved);
    }

    private function proof(): array
    {
        return [PrivilegedMfa::SESSION_KEY => ['user_id' => $this->admin->id, 'configuration' => app(PrivilegedMfa::class)->configuration($this->admin), 'verified_at' => now()->timestamp]];
    }

    public function test_all_approved_scope_allows_a_later_trusted_installed_app_without_reissuing_the_license(): void
    {
        $this->installFixture('RentalComposition');
        $this->apply($this->bundle(['app_scope' => 'all_approved', 'apps' => []]));
        $before = DB::table('verified_control_licenses')->first();
        $this->assertTrue(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.rental'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
        $this->installFixture('AllApprovedComposition');
        $this->assertTrue(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.notinstalled'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, '*'));
        $after = DB::table('verified_control_licenses')->first();
        $this->assertSame($before->signed_document, $after->signed_document);
        $this->assertSame($before->document_hash, $after->document_hash);
        $this->assertSame($before->revision, $after->revision);
        $this->assertDatabaseCount('organisation_apps', 0);
        $this->assertFalse(DB::table('role_permissions')->where('permission', 'like', 'future.%')->exists());
    }

    public function test_legacy_explicit_list_does_not_expand_when_a_new_app_is_installed(): void
    {
        $this->apply($this->bundle(['apps' => ['kampilo.rental']]));
        $this->installFixture('AllApprovedComposition');
        $this->assertTrue(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.rental'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.notinstalled'));
    }

    public function test_all_approved_scope_keeps_membership_activation_expiry_and_revocation_required(): void
    {
        $this->apply($this->bundle(['app_scope' => 'all_approved', 'apps' => []]));
        $this->installFixture('AllApprovedComposition');
        app(CentralPermissionRegistry::class)->register('kampilo.future', [new PermissionDefinition('7bad067e-6761-44cc-9bbd-9303282a7788', 'kampilo.future', 'future.records.read', 'Future', 'Read future', 'Synthetic future read.')]);
        app(CentralPermissionRegistry::class)->synchronize();
        $context = new ExecutionContext($this->admin->id, $this->organisation, (string) Str::uuid7());
        $roleId = DB::table('organisation_roles')->where('organisation_id', $this->organisation)->where('system_type', 'administrator')->value('id');
        DB::table('role_permissions')->insert(['organisation_id' => $this->organisation, 'role_id' => $roleId, 'permission' => 'future.records.read']);
        $this->assertFalse(app(Authorization::class)->allows($context, 'kampilo.future', 'future.records.read'));
        DB::table('organisation_apps')->insert(['organisation_id' => $this->organisation, 'app_id' => 'kampilo.future', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        try {
            app(Authorization::class)->require($context, 'kampilo.future', 'future.records.read');
            $this->fail('A new proven owner must complete their tenant Contact before opening a business app.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            $this->assertSame('contact_profile_completion_required', $error->getMessage());
        }
        $own = app(OwnContactProfile::class)->show($context);
        $request = Request::create('/synthetic-own-contact-completion', 'PATCH');
        $request->setUserResolver(fn () => $this->admin);
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);
        app(OwnContactProfile::class)->update($context, ['firstName' => $own['contact']['firstName'], 'lastName' => $own['contact']['lastName'], 'email' => $own['contact']['email'],
            'phone' => '+32 123 456 789', 'addressStreet' => 'Explicit tenant street', 'addressNumber' => '7', 'addressPostalCode' => '1000', 'addressCity' => 'Brussels', 'addressCountry' => 'Belgium', 'locale' => 'nl',
            'version' => $own['contact']['version'], 'membershipVersion' => $own['membershipVersion'], 'idempotencyKey' => (string) Str::uuid7()], $request);
        $this->assertTrue(app(Authorization::class)->allows($context, 'kampilo.future', 'future.records.read'));
        DB::table('memberships')->where('organisation_id', $this->organisation)->update(['status' => 'suspended']);
        $this->assertFalse(app(Authorization::class)->allows($context, 'kampilo.future', 'future.records.read'));
        DB::table('memberships')->where('organisation_id', $this->organisation)->update(['status' => 'active']);
        $this->travel(49)->hours();
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
        $this->assertFalse(app(Authorization::class)->allows($context, 'kampilo.future', 'future.records.read'));
        $this->travelBack();
        $this->apply($this->bundle(['app_scope' => 'all_approved', 'apps' => [], 'revision' => 2, 'status' => 'revoked'], false));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
        $this->assertFalse(app(Authorization::class)->allows($context, 'kampilo.future', 'future.records.read'));
    }

    public function test_unsigned_scope_mutation_is_rejected_by_signature_and_never_expands_rights(): void
    {
        $this->apply($this->bundle());
        $row = DB::table('verified_control_licenses')->first();
        $parts = explode('.', $row->signed_document);
        $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true, 16, JSON_THROW_ON_ERROR);
        $claims['document']['app_scope'] = 'all_approved';
        $parts[1] = rtrim(strtr(base64_encode(json_encode($claims, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        DB::table('verified_control_licenses')->update(['signed_document' => implode('.', $parts)]);
        $this->installFixture('AllApprovedComposition');
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.rental'));
        $this->assertFalse(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.future'));
    }

    public function test_scope_accepts_only_all_approved_and_is_rejected_on_other_document_types(): void
    {
        foreach (['*', 'all', '', null, ['all_approved']] as $scope) {
            try {
                \Tests\Support\SignedFixture::issue($this->doc(['app_scope' => $scope]), $this->private, 'test-key');
                $this->fail('Only the exact approved scope may be signed.');
            } catch (DocumentFailure $error) {
                $this->assertSame('document_invalid', $error->reason);
            }
        }
        try {
            $this->bundle(commandOverride: ['app_scope' => 'all_approved']);
            $this->fail('Provisioning must retain its closed schema.');
        } catch (DocumentFailure $error) {
            $this->assertSame('document_fields_invalid', $error->reason);
        }
    }

    public function test_legacy_explicit_uninstalled_entitlement_remains_distinct_from_business_access(): void
    {
        $this->apply($this->bundle());
        $this->installFixture('RentalComposition');
        $this->assertFalse(app(InstalledApps::class)->has('kampilo.hello'));
        $this->assertTrue(app(VerifiedLicenses::class)->appAllowed($this->organisation, 'kampilo.hello'));
        if (! array_filter(app(CentralPermissionRegistry::class)->declared(), fn (PermissionDefinition $definition) => $definition->key === 'hello.records.read')) {
            app(CentralPermissionRegistry::class)->register('kampilo.hello', [new PermissionDefinition('7bad067e-6761-44cc-9bbd-9303282a7789', 'kampilo.hello', 'hello.records.read', 'Hello', 'Read Hello', 'Synthetic explicit legacy read.')]);
        }
        app(CentralPermissionRegistry::class)->synchronize();
        $role = DB::table('organisation_roles')->where('organisation_id', $this->organisation)->where('system_type', 'administrator')->value('id');
        DB::table('role_permissions')->insert(['organisation_id' => $this->organisation, 'role_id' => $role, 'permission' => 'hello.records.read']);
        DB::table('organisation_apps')->insert(['organisation_id' => $this->organisation, 'app_id' => 'kampilo.hello', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $context = new ExecutionContext($this->admin->id, $this->organisation, (string) Str::uuid7());
        $this->assertFalse(app(Authorization::class)->allows($context, 'kampilo.hello', 'hello.records.read'));
    }

    public function test_explicit_signed_provision_creates_one_tenant_only_narrow_core_membership_and_license(): void
    {
        $bundle = $this->bundle();
        $result = $this->apply($bundle);
        $this->assertTrue($result['provisioned']);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'name' => 'Synthetic Control company']);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'user_id' => $this->admin->id]);
        $this->assertDatabaseCount('verified_control_licenses', 1);
        $this->assertDatabaseCount('organisation_apps', 0);
        $this->assertFalse(DB::table('role_permissions')->where('permission', 'like', 'hello.%')->exists());
        $this->assertTrue(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        $this->assertTrue($this->apply($bundle)['replayed']);
        $this->assertDatabaseCount('organisations', 1);
        $this->assertDatabaseCount('mutation_audit', 2);
    }

    public function test_license_alone_does_not_create_organisation_or_grant_membership(): void
    {
        try {
            $this->apply($this->bundle(provision: false));
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertDatabaseCount('organisations', 0);
        $this->assertDatabaseCount('memberships', 0);
        try {
            $this->apply($this->bundle(), false);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertDatabaseCount('verified_control_licenses', 0);
    }

    public function test_existing_tenant_license_import_does_not_add_membership_or_role(): void
    {
        DB::table('organisations')->insert(['id' => $this->organisation, 'name' => 'Other independent organisation', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->apply($this->bundle(provision: false));
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('organisation_roles', 0);
        $this->actingAs($this->admin)->getJson('/organisations/'.$this->organisation)->assertNotFound();
    }

    public static function bindings(): array
    {
        return [['instance'], ['environment'], ['signature'], ['key'], ['command_org'], ['command_instance'], ['command_expired']];
    }

    #[DataProvider('bindings')]
    public function test_wrong_signature_target_or_command_never_changes_data(string $mode): void
    {
        $bundle = match ($mode) {
            'instance' => $this->bundle(['instance_id' => (string) Str::uuid()]),'environment' => $this->bundle(['environment' => 'local']),
            'command_org' => $this->bundle(commandOverride: ['organisation_id' => (string) Str::uuid()]),'command_instance' => $this->bundle(commandOverride: ['instance_id' => (string) Str::uuid()]),
            'command_expired' => $this->bundle(commandOverride: ['issued_at' => now()->subHours(2)->timestamp, 'valid_until' => now()->subHour()->timestamp]),default => $this->bundle()
        };
        if ($mode === 'key') {
            config(['control_licenses.key_id' => 'unknown']);
        }
        if ($mode === 'signature') {
            $data = json_decode($bundle, true);
            $parts = explode('.', $data['entitlement']);
            $parts[1] = substr($parts[1], 0, -3).'AAA';
            $data['entitlement'] = implode('.', $parts);
            $bundle = json_encode($data, JSON_THROW_ON_ERROR);
        }
        try {
            $this->apply($bundle);
            $this->fail('Must reject invalid binding');
        } catch (DocumentFailure|HttpException) {
            $this->assertDatabaseCount('organisations', 0);
            $this->assertDatabaseCount('verified_control_licenses', 0);
            $this->assertDatabaseCount('mutation_audit', 0);
        }
    }

    public function test_monotone_revisions_conflict_and_invalid_refresh_preserves_cache(): void
    {
        $p1 = $this->bundle();
        $this->apply($p1);
        $p2 = $this->bundle(['revision' => 2], false);
        $this->apply($p2);
        foreach ([$p1, $this->bundle(['revision' => 2, 'apps' => []], false), $this->bundle(['revision' => 3, 'license_id' => (string) Str::uuid()], false)] as $stale) {
            try {
                $this->apply($stale);
                $this->fail();
            } catch (HttpException $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
        try {
            $this->apply($this->bundle(['revision' => 3, 'instance_id' => (string) Str::uuid()], false));
            $this->fail();
        } catch (DocumentFailure) {
            $this->assertTrue(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        }
        $this->assertDatabaseHas('verified_control_licenses', ['revision' => 2]);
        $this->assertDatabaseCount('mutation_audit', 3);
    }

    public function test_offline_cache_grace_expiry_and_signed_revocation_override_local_fixture(): void
    {
        $this->apply($this->bundle());
        DB::table('organisation_entitlements')->insert(['organisation_id' => $this->organisation, 'app_id' => 'kampilo.hello', 'status' => 'active', 'source' => 'test_fixture', 'valid_until' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);
        $this->travel(25)->hours();
        $this->assertTrue(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        $this->assertSame('grace', app(VerifiedLicenses::class)->listing($this->context())['licenses'][0]['status']);
        $this->travel(24)->hours();
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        $this->assertSame('expired', app(VerifiedLicenses::class)->listing($this->context())['licenses'][0]['status']);
        $this->travelBack();
        $this->apply($this->bundle(['revision' => 2, 'status' => 'revoked'], false));
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        $this->assertTrue(DB::table('organisations')->where('id', $this->organisation)->exists());
    }

    public function test_unsigned_cache_columns_or_removed_trust_cannot_create_rights(): void
    {
        $this->apply($this->bundle());
        DB::table('verified_control_licenses')->update(['revision' => 8]);
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
        DB::table('verified_control_licenses')->update(['revision' => 1]);
        config(['control_licenses.key_id' => 'removed']);
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
    }

    public function test_current_instance_authority_and_mfa_are_rechecked_even_for_retry(): void
    {
        $bundle = $this->bundle();
        $this->apply($bundle);
        $ctx = $this->context();
        DB::table('system_installations')->where('id', 1)->update(['administrator_id' => User::factory()->create()->id]);
        try {
            app(VerifiedLicenses::class)->import($ctx, $bundle, true);
            $this->fail();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('verified_control_licenses', 1);
    }

    public function test_ui_json_parity_unknown_fields_and_recent_mfa(): void
    {
        $bundle = $this->bundle();
        $this->actingAs($this->admin)->getJson('/installation/licenses')->assertForbidden();
        $this->withSession($this->proof())->getJson('/installation/licenses')->assertOk()->assertJsonPath('instance_id', $this->instance)->assertJsonPath('licenses', []);
        $this->postJson('/installation/licenses/import', ['bundle' => $bundle, 'allow_provisioning' => true, 'super_admin' => true])->assertUnprocessable();
        $this->postJson('/installation/licenses/import', ['bundle' => $bundle, 'allow_provisioning' => true])->assertCreated()->assertJsonPath('provisioned', true);
        $this->post('/installation/licenses/import', ['bundle' => $bundle, 'allow_provisioning' => true])->assertRedirect('/installation/licenses');
        $this->getJson('/installation/licenses')->assertOk()->assertJsonPath('licenses.0.organisation_id', $this->organisation)->assertJsonPath('licenses.0.status', 'active');
        $this->actingAs(User::factory()->create())->getJson('/installation/licenses')->assertForbidden();
    }

    public function test_audit_failure_rolls_back_license_provisioning_and_all_roles(): void
    {
        app()->instance(MutationRecorder::class, new class implements MutationRecorder
        {
            public function record(ExecutionContext $context, string $operation, string $resourceId, int $resourceVersion, array $changedFields, ?string $eventType = null): void
            {
                throw new \RuntimeException('SYNTHETIC_AUDIT_FAILURE');
            }
        });
        try {
            $this->apply($this->bundle());
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('SYNTHETIC_AUDIT_FAILURE', $e->getMessage());
        }
        foreach (['organisations', 'memberships', 'role_permissions', 'verified_control_licenses', 'organisation_provisioning'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    #[DataProvider('displayScopes')]
    public function test_verified_licence_scope_is_opt_in_for_json_and_always_shown_in_browser(array $override, string $scope): void
    {
        $this->apply($this->bundle($override));
        $this->actingAs($this->admin)->withSession($this->proof());
        $this->getJson('/installation/licenses')->assertOk()->assertJsonMissingPath('licenses.0.app_scope')->assertJsonPath('licenses.0.apps', ['kampilo.hello']);
        $this->getJson('/installation/licenses?includeAppScope=0')->assertOk()->assertJsonMissingPath('licenses.0.app_scope');
        $this->getJson('/installation/licenses?includeAppScope=1')->assertOk()->assertJsonPath('licenses.0.app_scope', $scope)->assertJsonPath('licenses.0.apps', ['kampilo.hello']);
        $this->get('/installation/licenses')->assertOk()->assertInertia(fn (Assert $page) => $page->component('installation/licenses')->where('licenses.0.app_scope', $scope));
        foreach (['2', 'true', '1x', ''] as $value) {
            $this->getJson('/installation/licenses?includeAppScope='.$value)->assertUnprocessable();
        }
        $this->getJson('/installation/licenses?includeAppScope=1&unknown=1')->assertUnprocessable();
        $this->actingAs(User::factory()->create())->getJson('/installation/licenses?includeAppScope=1')->assertForbidden();
    }

    public static function displayScopes(): array
    {
        return ['legacy literal' => [[], 'literal'], 'verified all-in' => [['app_scope' => 'all_approved'], 'all_approved']];
    }

    public function test_expired_or_invalid_documents_have_unknown_scope_and_no_unverified_app_snapshot(): void
    {
        $this->apply($this->bundle(['app_scope' => 'all_approved']));
        $this->travel(3)->days();
        $this->actingAs($this->admin)->withSession($this->proof());
        $this->getJson('/installation/licenses?includeAppScope=1')->assertOk()->assertJsonPath('licenses.0.status', 'expired')->assertJsonPath('licenses.0.app_scope', 'unknown')->assertJsonPath('licenses.0.apps', []);
        DB::table('verified_control_licenses')->where('organisation_id', $this->organisation)->update(['signed_document' => 'tampered-not-a-license']);
        $this->getJson('/installation/licenses?includeAppScope=1')->assertOk()->assertJsonPath('licenses.0.status', 'invalid')->assertJsonPath('licenses.0.app_scope', 'unknown')->assertJsonPath('licenses.0.apps', []);
    }

    public function test_opt_in_scope_requires_the_current_stored_licence_identity_and_revision(): void
    {
        $this->apply($this->bundle(['app_scope' => 'all_approved']));
        DB::table('verified_control_licenses')->where('organisation_id', $this->organisation)->update(['revision' => 2]);
        $this->actingAs($this->admin)->withSession($this->proof());
        $this->getJson('/installation/licenses')->assertOk()->assertJsonMissingPath('licenses.0.app_scope');
        $this->getJson('/installation/licenses?includeAppScope=1')->assertOk()->assertJsonPath('licenses.0.status', 'invalid')->assertJsonPath('licenses.0.app_scope', 'unknown')->assertJsonPath('licenses.0.apps', []);
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation, 'kampilo.hello'));
    }
}
