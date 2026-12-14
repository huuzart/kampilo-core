<?php

namespace Tests\Feature;

use App\Identity\Access\OriginalOwnerBootstrap;
use App\Identity\AccountActivation;
use App\Identity\ActivationBroker;
use App\Identity\WelcomeDelivery;
use App\Identity\WelcomeMail;
use App\Licensing\VerifiedLicenses;
use App\Models\User;
use App\Organisations\ControlOnboarding;
use App\Organisations\ProvisioningContext;
use App\Security\GroupPermissions;
use App\Security\PrivilegedMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\MutationRecorder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ControlOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private string $instance;

    private string $organisation;

    private string $command;

    private string $license;

    private string $private;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->instance = (string) Str::uuid7();
        $this->organisation = (string) Str::uuid7();
        $this->command = (string) Str::uuid7();
        $this->license = (string) Str::uuid7();
        DB::table('system_installations')->where('id', 1)->update(['state' => 'installed', 'instance_id' => $this->instance, 'administrator_id' => User::factory()->create()->id, 'installed_at' => now()]);
        $keys = sodium_crypto_sign_keypair();
        $this->private = tempnam(sys_get_temp_dir(), 'k2-key-');
        $this->public = tempnam(sys_get_temp_dir(), 'k2-pub-');
        file_put_contents($this->private, sodium_crypto_sign_secretkey($keys));
        file_put_contents($this->public, sodium_crypto_sign_publickey($keys));
        config(['control_licenses.key_id' => 'test-key', 'control_licenses.public_key_path' => $this->public]);
    }

    protected function tearDown(): void
    {
        @unlink($this->private);
        @unlink($this->public);
        parent::tearDown();
    }

    private function resendDocument(array $override = []): string
    {
        return \Tests\Support\SignedFixture::issue(array_replace(['document_type' => 'resend_welcome', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $this->organisation, 'organisation_name' => 'Synthetische vereniging', 'expected_admin_email' => 'verantwoordelijke@example.test', 'command_id' => (string) Str::uuid7(), 'issued_at' => now()->timestamp, 'valid_until' => now()->addHour()->timestamp], $override), $this->private, 'test-key');
    }

    public function test_resend_rotates_pending_challenge_replays_without_second_effect_and_preserves_account(): void
    {
        $first = $this->provision();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        $proof = $this->activation($first);
        $account = User::query()->where('email', 'verantwoordelijke@example.test')->sole();
        $password = $account->password;
        DB::table('identity_welcome_deliveries')->where('activation_id', $proof['id'])->update(['status' => 'provideraccepted']);
        $document = $this->resendDocument();
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $document])->assertCreated()->assertJsonPath('welcome_state', 'queued');
        $this->assertFalse(app(ActivationBroker::class)->broker()->tokenExists($account, $proof['token']));
        $encrypted = DB::table('identity_welcome_deliveries')->where('activation_id', $proof['id'])->value('encrypted_url');
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $document])->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame($encrypted, DB::table('identity_welcome_deliveries')->where('activation_id', $proof['id'])->value('encrypted_url'));
        $this->assertSame($password, $account->fresh()->password);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
        parse_str((string) parse_url(Crypt::decryptString($encrypted), PHP_URL_QUERY), $query);
        $this->assertSame($proof['id'], app(AccountActivation::class)->preview($proof['id'], $query['token'])['activationId']);
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument()])->assertStatus(429);
    }

    public function test_resend_refuses_revocation_activation_recipient_changes_and_processing_delivery(): void
    {
        $this->provision();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument(['expected_admin_email' => 'other@example.test'])])->assertConflict();
        DB::table('identity_welcome_deliveries')->update(['status' => 'processing']);
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument()])->assertConflict();
        DB::table('identity_welcome_deliveries')->update(['status' => 'provideraccepted']);
        DB::table('control_onboardings')->update(['status' => 'accepted']);
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument()])->assertConflict();
        DB::table('control_onboardings')->update(['status' => 'pending']);
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['revision' => 2, 'status' => 'revoked']));
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument()])->assertConflict();
        $this->assertDatabaseCount('control_protocol_receipts', 3);
    }

    public function test_resend_coherently_rotates_shared_account_invitations_but_only_queues_selected_mail(): void
    {
        $first = $this->provision();
        $secondOrg = (string) Str::uuid7();
        app(ControlOnboarding::class)->provision($this->command(['organisation_id' => $secondOrg, 'command_id' => (string) Str::uuid7()]));
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        DB::table('identity_welcome_deliveries')->update(['status' => 'provideraccepted']);
        $this->postJson('/api/v1/instance/welcome-resend', ['document' => $this->resendDocument()])->assertCreated();
        $this->assertSame(1, DB::table('identity_welcome_deliveries')->where('status', 'queued')->count());
        $this->assertDatabaseHas('identity_welcome_deliveries', ['organisation_id' => $secondOrg, 'status' => 'provideraccepted']);
        $old = $this->activation($first);
        $this->get('/welcome/'.$old['id'].'?token='.$old['token'])->assertNotFound();
        $tokens = DB::table('identity_welcome_deliveries')->get()->map(function ($row): string {
            parse_str((string) parse_url(Crypt::decryptString($row->encrypted_url), PHP_URL_QUERY), $query);

            return $query['token'];
        });
        $this->assertCount(1, $tokens->unique());
    }

    private function profile(): array
    {
        return ['address_street' => 'Proefstraat', 'address_number' => '1', 'address_postal_code' => '3000', 'address_city' => 'Leuven', 'address_country' => 'België', 'email' => 'vereniging@example.test', 'phone' => '+32 470 12 34 56'];
    }

    private function command(array $override = []): string
    {
        return \Tests\Support\SignedFixture::issue(array_replace(['document_type' => 'provision_organisation_admin', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $this->organisation, 'organisation_name' => 'Synthetische vereniging', 'organisation_profile' => [...$this->profile(), 'company_number' => null], 'administrator' => [...$this->profile(), 'first_name' => 'Voornaam', 'name' => 'Verantwoordelijke', 'email' => 'verantwoordelijke@example.test'], 'command_id' => $this->command, 'issued_at' => now()->timestamp, 'valid_until' => now()->addHour()->timestamp], $override), $this->private, 'test-key');
    }

    private function entitlement(array $override = []): string
    {
        return \Tests\Support\SignedFixture::issue(array_replace(['document_type' => 'entitlement', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $this->organisation, 'license_id' => $this->license, 'revision' => 1, 'status' => 'active', 'apps' => ['kampilo.hello'], 'issued_at' => now()->timestamp, 'expires_at' => now()->addDay()->timestamp, 'grace_until' => now()->addDays(2)->timestamp], $override), $this->private, 'test-key');
    }

    private function provision(): array
    {
        return app(ControlOnboarding::class)->provision($this->command());
    }

    private function activation(array $receipt): array
    {
        parse_str((string) parse_url($receipt['activation_url'], PHP_URL_QUERY), $query);

        return ['id' => $receipt['activation_id'], 'token' => $query['token']];
    }

    private function activate(): User
    {
        $proof = $this->activation($this->provision());

        return app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'], null);
    }

    private function mfa(User $user): ProvisioningContext
    {
        $user->forceFill(['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_recovery_codes' => encrypt(json_encode([Str::random(32)], JSON_THROW_ON_ERROR)), 'two_factor_confirmed_at' => now()])->save();

        return new ProvisioningContext($user->id, (string) Str::uuid7(), app(PrivilegedMfa::class)->configuration($user), now()->timestamp);
    }

    private function bundle(string $token): string
    {
        return json_encode(['entitlement' => $token, 'provisioning' => null], JSON_THROW_ON_ERROR);
    }

    public function test_control_protocol_creates_pending_tenant_admin_profile_and_one_encrypted_welcome_without_implicit_apps(): void
    {
        $token = $this->command();
        $first = $this->postJson('/api/v1/instance/provisioning', ['document' => $token])->assertCreated()->json();
        $this->assertSame('pending_license', $first['status']);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'pending_license']);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
        $admin = User::query()->where('email', 'verantwoordelijke@example.test')->firstOrFail();
        $this->assertTrue($admin->hasCompleteProfile());
        $this->assertNull($admin->email_verified_at);
        $this->assertFalse($admin->hasConfirmedIdentity());
        $this->assertFalse($admin->hasEnabledTwoFactorAuthentication());
        $this->assertDatabaseCount('organisation_apps', 0);
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $this->assertFalse(DB::table('role_permissions')->where('permission', 'like', 'hello.%')->exists());
        $encrypted = DB::table('identity_welcome_deliveries')->value('encrypted_url');
        $this->assertNotSame($first['activation_url'], $encrypted);
        $this->postJson('/api/v1/instance/provisioning', ['document' => $token])->assertOk()->assertJsonPath('replayed', true);
        $this->assertDatabaseCount('control_onboardings', 1);
        $this->assertDatabaseCount('identity_welcome_deliveries', 1);
        $this->assertDatabaseCount('control_protocol_receipts', 1);
        $this->postJson('/api/v1/instance/provisioning', ['document' => $this->command(['organisation_name' => 'Changed'])])->assertConflict();
    }

    public static function invalidTargets(): array
    {
        return [['instance'], ['environment'], ['expired'], ['untrusted'], ['unsigned'], ['fields']];
    }

    #[DataProvider('invalidTargets')]
    public function test_machine_wrong_binding_or_untrusted_input_never_creates_tenant(string $mode): void
    {
        $token = $this->command(match ($mode) {
            'instance' => ['instance_id' => (string) Str::uuid()],
            'environment' => ['environment' => 'production'],
            'expired' => ['issued_at' => now()->subHours(2)->timestamp, 'valid_until' => now()->subHour()->timestamp],
            default => [],
        });
        if ($mode === 'untrusted') {
            config(['control_licenses.key_id' => 'other-key']);
        }
        if ($mode === 'unsigned') {
            $token = 'unsigned';
        }
        $response = $this->postJson('/api/v1/instance/provisioning', ['document' => $token, ...($mode === 'fields' ? ['super_admin' => true] : [])]);
        $response->assertStatus($mode === 'fields' ? 422 : 403);
        $this->assertDatabaseCount('organisations', 0);
        $this->assertDatabaseCount('identity_welcome_deliveries', 0);
    }

    public function test_framework_activation_is_single_use_keeps_email_unverified_and_pending_tenant_visible(): void
    {
        $proof = $this->activation($this->provision());
        $this->getJson('/welcome/'.$proof['id'].'?token='.$proof['token'])->assertOk()->assertJsonPath('accountMode', 'new');
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'])->assertOk()->assertJsonPath('email_verified', false);
        $user = User::query()->where('email', 'verantwoordelijke@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Chosen-local-password-123!', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->hasConfirmedIdentity());
        $this->assertFalse(Password::broker('onboarding')->tokenExists($user, $proof['token']));
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'user_id' => $user->id, 'status' => 'active']);
        $this->getJson('/dashboard')->assertOk()->assertJsonPath('organisations.0.onboardingUrl', '/organisations/'.$this->organisation.'/onboarding');
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('mfaReady', false);
        $this->get('/organisations/'.$this->organisation)->assertRedirect('/organisations/'.$this->organisation.'/onboarding');
        $this->getJson('/organisations/'.$this->organisation.'/apps')->assertNotFound();
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token'], 'password' => 'Changed-password-123!', 'password_confirmation' => 'Changed-password-123!'])->assertNotFound();
    }

    public function test_activation_expiry_invalid_token_and_mass_assignment_cannot_claim_account(): void
    {
        $proof = $this->activation($this->provision());
        $this->getJson('/welcome/'.$proof['id'].'?token=wrong')->assertNotFound();
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!', 'email_verified_at' => now()->toISOString()])->assertUnprocessable();
        $this->travel(25)->hours();
        $this->getJson('/welcome/'.$proof['id'].'?token='.$proof['token'])->assertNotFound();
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
    }

    public function test_existing_account_requires_matching_authenticated_identity_and_preserves_password_and_profile(): void
    {
        $existing = User::factory()->create(['email' => 'verantwoordelijke@example.test', 'name' => 'Preserved name']);
        $original = $existing->password;
        $proof = $this->activation($this->provision());
        $this->getJson('/welcome/'.$proof['id'].'?token='.$proof['token'])->assertOk()->assertJsonPath('accountMode', 'existing');
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token']])->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson('/welcome/'.$proof['id'], ['token' => $proof['token']])->assertForbidden();
        $this->actingAs($existing)->postJson('/welcome/'.$proof['id'], ['token' => $proof['token'], 'password' => 'Overwritten-password-123!'])->assertUnprocessable();
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token']])->assertOk();
        $this->assertSame($original, $existing->fresh()->password);
        $this->assertSame('Preserved name', $existing->fresh()->name);
    }

    public function test_future_provision_uses_signed_scoped_contact_profile_without_copying_existing_account_or_company_data(): void
    {
        // Keep the login observer's two operational timestamps at one exact framework time.
        $frozen = $this->freezeTime();
        $existing = User::factory()->create(['email' => 'verantwoordelijke@example.test', 'first_name' => 'Private first', 'name' => 'Private global name', 'phone' => '+32000000003', 'address_street' => 'Private street', 'address_number' => '99', 'address_postal_code' => '9999', 'address_city' => 'Private city', 'address_country' => 'BE', 'two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()]);
        $private = $existing->refresh()->getRawOriginal();
        $registered = ['first_name' => 'Registered first', 'name' => 'Registered last', 'email' => $existing->email, 'phone' => '+32 470/00 00 00', 'address_street' => 'Registered street', 'address_number' => '7', 'address_postal_code' => '7000', 'address_city' => 'Registered city', 'address_country' => 'NL'];
        $document = $this->command(['administrator' => $registered]);
        $receipt = $this->postJson('/api/v1/instance/provisioning', ['document' => $document])->assertCreated()->json();
        $member = DB::table('memberships')->where('organisation_id', $this->organisation)->where('user_id', $existing->id)->sole();
        $contact = DB::table('contacts')->where('organisation_id', $this->organisation)->sole();
        $this->assertSame($receipt['activation_id'], $contact->public_id);
        $this->assertSame('Registered first', $contact->first_name);
        $this->assertSame('Registered last', $contact->last_name);
        foreach (['email', 'phone', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country'] as $field) {
            $this->assertSame($registered[$field], $contact->$field, $field);
        }
        $this->assertSame('Registered first', $member->first_name);
        $this->assertSame('Registered last', $member->last_name);
        $this->assertSame($registered['email'], $member->email);
        $this->assertNull($member->contact_id);
        $this->assertSame('pending', $member->status);
        $this->assertDatabaseCount('contact_account_links', 0);
        $this->assertFalse(app(Authorization::class)->allows(new ExecutionContext($existing->id, $this->organisation, (string) Str::uuid7()), 'core', 'core.users.view'));
        $this->assertSame($private, $existing->fresh()->getRawOriginal());
        $this->postJson('/api/v1/instance/provisioning', ['document' => $document])->assertOk()->assertJsonPath('replayed', true);
        $this->assertDatabaseCount('contacts', 1);
        $baseline = DB::table('delegation_limits')->where('organisation_id', $this->organisation)->get()->toJson();
        $contactBefore = DB::table('contacts')->where('id', $contact->id)->first();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['apps' => []]));
        $proof = $this->activation($receipt);
        $this->actingAs($existing)->postJson('/welcome/'.$proof['id'], ['token' => $proof['token']])->assertOk();
        $this->assertDatabaseHas('memberships', ['id' => $member->id, 'status' => 'active', 'contact_id' => $contact->id]);
        $this->assertDatabaseHas('contact_account_links', ['organisation_id' => $this->organisation, 'contact_id' => $contact->id, 'user_id' => $existing->id, 'status' => 'active', 'source' => 'accepted_control_onboarding']);
        $this->assertEquals($contactBefore, DB::table('contacts')->where('id', $contact->id)->first());
        $acceptedAccount = $existing->fresh()->getRawOriginal();
        $operational = ['last_login_at' => true];
        $this->assertSame(array_diff_key($private, $operational), array_diff_key($acceptedAccount, $operational));
        $this->assertSame($existing->fromDateTime($frozen), $acceptedAccount['last_login_at']);
        $this->assertSame($acceptedAccount['last_login_at'], $acceptedAccount['updated_at']);
        $this->assertSame($baseline, DB::table('delegation_limits')->where('organisation_id', $this->organisation)->get()->toJson());
        $this->assertDatabaseCount('contacts', 1);
    }

    public static function oversizedRegisteredContactFields(): array
    {
        return [['first_name'], ['name'], ['address_city']];
    }

    #[DataProvider('oversizedRegisteredContactFields')]
    public function test_signed_registered_contact_over_storage_limits_is_rejected_before_any_write(string $field): void
    {
        $registered = [...$this->profile(), 'first_name' => 'Registered first', 'name' => 'Registered last', 'email' => 'verantwoordelijke@example.test', $field => str_repeat('x', 101)];
        $before = [];
        foreach (['users', 'organisations', 'contacts', 'memberships', 'contact_account_links', 'organisation_roles', 'membership_roles', 'role_permissions', 'delegation_limits', 'control_onboardings', 'control_protocol_receipts', 'identity_welcome_deliveries', 'identity_access_receipts'] as $table) {
            $before[$table] = DB::table($table)->get()->toJson();
        }
        $this->postJson('/api/v1/instance/provisioning', ['document' => $this->command(['administrator' => $registered])])->assertUnprocessable();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->get()->toJson(), $table);
        }
    }

    public function test_responsible_upload_requires_current_mfa_own_tenant_and_activates_without_app_permissions(): void
    {
        $user = $this->activate();
        $token = $this->entitlement();
        $this->actingAs($user)->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($token)])->assertForbidden();
        $context = $this->mfa($user);
        $this->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]])
            ->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($token), 'organisation_id' => 'other'])->assertUnprocessable();
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($token)])->assertCreated();
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($token)])->assertOk();
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'active']);
        $this->getJson('/organisations/'.$this->organisation.'/apps')->assertOk();
        $this->assertDatabaseCount('organisation_apps', 0);
        $this->assertFalse(DB::table('role_permissions')->where('permission', 'like', 'hello.%')->exists());
        $this->flushSession();
        $this->actingAs(User::factory()->create())->getJson('/organisations/'.$this->organisation.'/onboarding')->assertNotFound();
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($token)])->assertNotFound();
    }

    public function test_control_first_entitlement_activates_without_upload_and_revocation_retains_data(): void
    {
        $user = $this->activate();
        $token = $this->entitlement();
        $this->postJson('/api/v1/instance/licenses', ['document' => $token])->assertCreated();
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'active']);
        $this->assertNotNull(DB::table('control_organisation_profiles')->where('organisation_id', $this->organisation)->value('licensed_at'));
        $ctx = $this->mfa($user);
        app(VerifiedLicenses::class)->importForTenant($ctx, $this->organisation, $this->bundle($token));
        $this->assertTrue(app(VerifiedLicenses::class)->organisationAllowed($this->organisation));
        $this->postJson('/api/v1/instance/licenses', ['document' => $this->entitlement(['revision' => 2, 'status' => 'revoked', 'apps' => []])])->assertCreated();
        $this->assertFalse(app(VerifiedLicenses::class)->organisationAllowed($this->organisation));
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'license_blocked']);
        $this->actingAs($user)->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('license.status', 'revoked');
        $this->getJson('/organisations/'.$this->organisation.'/apps')->assertNotFound();
        $this->postJson('/api/v1/instance/licenses', ['document' => $token])->assertConflict();
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'user_id' => $user->id, 'status' => 'active']);
    }

    public function test_welcome_is_only_one_identity_mail_and_fake_transport_is_explicit(): void
    {
        Notification::fake();
        $this->provision();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        $result = app(WelcomeDelivery::class)->run();
        $this->assertSame(['processed' => 1, 'transport' => 'local_fake_only'], $result);
        Notification::assertSentOnDemand(WelcomeMail::class);
        $this->assertSame(0, app(WelcomeDelivery::class)->run()['processed']);
        $this->assertDatabaseHas('identity_welcome_deliveries', ['status' => 'fakeaccepted']);
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_activation_audit_failure_rolls_back_password_membership_and_broker_consumption(): void
    {
        $proof = $this->activation($this->provision());
        app()->instance(MutationRecorder::class, new class implements MutationRecorder
        {
            public function record(ExecutionContext $context, string $operation, string $resourceId, int $resourceVersion, array $changedFields, ?string $eventType = null): void
            {
                throw new \RuntimeException('SYNTHETIC_AUDIT_FAILURE');
            }
        });
        try {
            app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'], null);
            $this->fail();
        } catch (\RuntimeException $error) {
            $this->assertSame('SYNTHETIC_AUDIT_FAILURE', $error->getMessage());
        }
        $user = User::query()->where('email', 'verantwoordelijke@example.test')->firstOrFail();
        $this->assertFalse($user->hasConfirmedIdentity());
        $this->assertTrue(Password::broker('onboarding')->tokenExists($user, $proof['token']));
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
    }

    public function test_wrong_tenant_license_and_revoked_permission_or_mfa_do_not_activate(): void
    {
        $user = $this->activate();
        $context = $this->mfa($user);
        try {
            app(VerifiedLicenses::class)->importForTenant($context, $this->organisation, $this->bundle($this->entitlement(['organisation_id' => (string) Str::uuid7()])));
            $this->fail();
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $user->forceFill(['two_factor_confirmed_at' => null])->save();
        try {
            app(VerifiedLicenses::class)->importForTenant($context, $this->organisation, $this->bundle($this->entitlement()));
            $this->fail();
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $context = $this->mfa($user);
        DB::table('role_permissions')->where('organisation_id', $this->organisation)->where('permission', 'core.licenses.activate')->delete();
        try {
            app(VerifiedLicenses::class)->importForTenant($context, $this->organisation, $this->bundle($this->entitlement()));
            $this->fail();
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'pending_license']);
    }

    public function test_expiry_blocks_active_tenant_but_identity_security_and_own_license_remain_reachable(): void
    {
        $user = $this->activate();
        app(VerifiedLicenses::class)->importForTenant($this->mfa($user), $this->organisation, $this->bundle($this->entitlement()));
        $this->travel(49)->hours();
        $this->actingAs($user)->getJson('/dashboard')->assertOk()->assertJsonPath('organisations.0.status', 'license_blocked');
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('license.status', 'expired');
        $this->getJson('/organisations/'.$this->organisation.'/apps')->assertForbidden();
        $this->getJson('/settings/profile')->assertOk()->assertJsonPath('meta.email_verified', false);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'user_id' => $user->id, 'status' => 'active']);
    }

    public function test_pending_revocation_suppresses_the_single_welcome(): void
    {
        Notification::fake();
        $this->provision();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['status' => 'revoked', 'apps' => []]));
        app(WelcomeDelivery::class)->run();
        Notification::assertNothingSent();
        $this->assertDatabaseHas('identity_welcome_deliveries', ['status' => 'suppressed']);
    }

    public function test_email_change_removes_controlled_identity_confirmation(): void
    {
        $user = $this->activate();
        $this->assertTrue($user->hasConfirmedIdentity());
        $user->forceFill(['email' => 'changed@example.test'])->save();
        $this->assertNull($user->fresh()->identity_activated_at);
        $this->assertFalse($user->fresh()->hasConfirmedIdentity());
    }

    public function test_current_authorised_license_audit_failure_rolls_back_first_activation(): void
    {
        $user = $this->activate();
        $context = $this->mfa($user);
        app()->instance(MutationRecorder::class, new class implements MutationRecorder
        {
            public function record(ExecutionContext $context, string $operation, string $resourceId, int $resourceVersion, array $changedFields, ?string $eventType = null): void
            {
                throw new \RuntimeException('SYNTHETIC_AUDIT_FAILURE');
            }
        });
        try {
            app(VerifiedLicenses::class)->importForTenant($context, $this->organisation, $this->bundle($this->entitlement()));
            $this->fail();
        } catch (\RuntimeException $error) {
            $this->assertSame('SYNTHETIC_AUDIT_FAILURE', $error->getMessage());
        }
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'pending_license']);
        $this->assertDatabaseHas('control_organisation_profiles', ['organisation_id' => $this->organisation, 'licensed_at' => null]);
    }

    public function test_unconfigured_log_mailer_cannot_emit_activation_tokens(): void
    {
        $this->provision();
        config(['mail.default' => 'log']);
        try {
            app(WelcomeDelivery::class)->run();
            $this->fail();
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseHas('identity_welcome_deliveries', ['status' => 'queued', 'attempted_at' => null]);
    }

    public function test_replaced_framework_challenge_suppresses_old_welcome(): void
    {
        Notification::fake();
        $receipt = $this->provision();
        $user = User::query()->where('email', 'verantwoordelijke@example.test')->firstOrFail();
        Password::broker('onboarding')->createToken($user);
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(WelcomeDelivery::class)->run();
        Notification::assertNothingSent();
        $this->assertDatabaseHas('identity_welcome_deliveries', ['activation_id' => $receipt['activation_id'], 'status' => 'suppressed']);
    }

    public function test_two_pending_tenants_share_one_account_and_keep_first_challenge_usable(): void
    {
        $first = $this->provision();
        $proof = $this->activation($first);
        $secondId = (string) Str::uuid7();
        $second = app(ControlOnboarding::class)->provision($this->command(['organisation_id' => $secondId, 'command_id' => (string) Str::uuid7()]));
        $secondProof = $this->activation($second);
        $this->assertSame($proof['token'], $secondProof['token']);
        $this->assertDatabaseCount('users', 2); // Separate installation owner plus one tenant account.
        $this->assertDatabaseCount('memberships', 2);
        $this->getJson('/welcome/'.$proof['id'].'?token='.$proof['token'])->assertOk()->assertJsonCount(2, 'organisations');
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['organisation_id' => $secondId, 'license_id' => (string) Str::uuid7()]));
        $user = app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'], null);
        $this->assertTrue($user->hasConfirmedIdentity());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        $this->assertSame(2, DB::table('memberships')->where('user_id', $user->id)->where('status', 'active')->count());
        $this->assertDatabaseCount('verified_control_licenses', 2);
        $this->getJson('/welcome/'.$secondProof['id'].'?token='.$secondProof['token'])->assertNotFound();
    }

    public function test_shared_existing_account_preserves_password_profile_mfa_and_current_revocation(): void
    {
        $user = User::factory()->create(['email' => 'verantwoordelijke@example.test', 'name' => 'Preserved name']);
        $this->mfa($user);
        $before = $user->fresh()->only(['password', 'name', 'two_factor_secret', 'two_factor_confirmed_at']);
        $proof = $this->activation($this->provision());
        $secondId = (string) Str::uuid7();
        app(ControlOnboarding::class)->provision($this->command(['organisation_id' => $secondId, 'command_id' => (string) Str::uuid7()]));
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['organisation_id' => $secondId, 'license_id' => (string) Str::uuid7(), 'status' => 'revoked', 'apps' => []]));
        app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token']], $user);
        $this->assertEquals($before, $user->fresh()->only(array_keys($before)));
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'user_id' => $user->id, 'status' => 'active']);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $secondId, 'user_id' => $user->id, 'status' => 'pending']);
        $this->assertDatabaseHas('organisations', ['id' => $secondId, 'status' => 'license_blocked']);
    }

    public function test_hosted_tenant_is_licensed_automatically_before_welcome_without_upload_or_implicit_apps(): void
    {
        config(['control_onboarding.management' => 'control']);
        Notification::fake();
        $receipt = $this->provision();
        $this->assertSame(0, app(WelcomeDelivery::class)->run()['processed']);
        $this->assertDatabaseHas('identity_welcome_deliveries', ['status' => 'queued', 'attempted_at' => null]);
        $document = $this->entitlement();
        $this->postJson('/api/v1/instance/licenses', ['document' => $document])->assertCreated()->assertJsonPath('status', 'active');
        // A replay resends identical signed bytes, including across a real timestamp boundary.
        $this->travel(2)->seconds();
        $this->postJson('/api/v1/instance/licenses', ['document' => $document])->assertOk()->assertJsonPath('replayed', true);
        // A newly signed, changed payload at the same revision is correctly rejected.
        $this->postJson('/api/v1/instance/licenses', ['document' => $this->entitlement()])->assertConflict();
        $this->assertDatabaseCount('verified_control_licenses', 1);
        $this->assertDatabaseCount('control_protocol_receipts', 2);
        $this->assertSame(1, app(WelcomeDelivery::class)->run()['processed']);
        Notification::assertSentOnDemand(WelcomeMail::class);
        $proof = $this->activation($receipt);
        $user = app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'], null);
        $this->actingAs($user)->getJson('/dashboard')->assertOk()->assertJsonCount(1, 'organisations');
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('canUpload', false)->assertJsonPath('managedByControl', true);
        $context = $this->mfa($user);
        try {
            app(VerifiedLicenses::class)->importForTenant($context, $this->organisation, $this->bundle($this->entitlement()));
            $this->fail('Hosted user must not replace the Control licence.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseCount('organisation_apps', 0);
        $this->assertFalse(DB::table('role_permissions')->where('permission', 'like', 'hello.%')->exists());
        // Protected tenant ownership does not permit hosted licence replacement.
        $this->assertFalse(DB::table('delegation_limits')->where('permission', 'core.licenses.activate')->exists());
    }

    public function test_revocation_or_expiry_before_identity_accept_never_reopens_the_tenant(): void
    {
        $proof = $this->activation($this->provision());
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['revision' => 2, 'status' => 'revoked', 'apps' => []]));
        $this->postJson('/welcome/'.$proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'])->assertNotFound();
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'license_blocked']);
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['revision' => 3, 'expires_at' => now()->addHour()->timestamp, 'grace_until' => now()->addHours(2)->timestamp]));
        $this->travel(3)->hours();
        $this->getJson('/welcome/'.$proof['id'].'?token='.$proof['token'])->assertNotFound();
        $this->assertDatabaseHas('memberships', ['organisation_id' => $this->organisation, 'status' => 'pending']);
    }

    public function test_skipped_revoked_invitation_does_not_block_a_later_tenant_or_allow_password_replacement(): void
    {
        $first = $this->provision();
        $proof = $this->activation($first);
        $revokedId = (string) Str::uuid7();
        $skipped = app(ControlOnboarding::class)->provision($this->command(['organisation_id' => $revokedId, 'command_id' => (string) Str::uuid7()]));
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['organisation_id' => $revokedId, 'license_id' => (string) Str::uuid7(), 'status' => 'revoked', 'apps' => []]));
        $user = app(AccountActivation::class)->accept($proof['id'], ['token' => $proof['token'], 'password' => 'Chosen-local-password-123!', 'password_confirmation' => 'Chosen-local-password-123!'], null);
        $password = $user->password;
        $laterId = (string) Str::uuid7();
        $later = app(ControlOnboarding::class)->provision($this->command(['organisation_id' => $laterId, 'command_id' => (string) Str::uuid7()]));
        $laterProof = $this->activation($later);
        $this->assertNotSame($proof['token'], $laterProof['token']);
        $this->getJson('/welcome/'.$laterProof['id'].'?token='.$laterProof['token'])->assertOk()->assertJsonPath('accountMode', 'existing');
        $this->postJson('/welcome/'.$skipped['activation_id'], ['token' => $laterProof['token'], 'password' => 'Malicious-replacement-123!', 'password_confirmation' => 'Malicious-replacement-123!'])->assertForbidden();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement(['organisation_id' => $laterId, 'license_id' => (string) Str::uuid7()]));
        app(AccountActivation::class)->accept($laterProof['id'], ['token' => $laterProof['token']], $user);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $laterId, 'user_id' => $user->id, 'status' => 'active']);
        $this->assertDatabaseHas('memberships', ['organisation_id' => $revokedId, 'user_id' => $user->id, 'status' => 'pending']);
    }

    public function test_waiting_for_first_licence_does_not_starve_a_later_valid_welcome(): void
    {
        Notification::fake();
        for ($index = 0; $index < 10; $index++) {
            app(ControlOnboarding::class)->provision($this->command(['organisation_id' => (string) Str::uuid7(), 'command_id' => (string) Str::uuid7()]));
        }
        $licensed = $this->provision();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        $this->assertSame(1, app(WelcomeDelivery::class)->run(10)['processed']);
        $this->assertDatabaseHas('identity_welcome_deliveries', ['activation_id' => $licensed['activation_id'], 'status' => 'fakeaccepted']);
        $this->assertSame(10, DB::table('identity_welcome_deliveries')->where('status', 'queued')->whereNull('attempted_at')->count());
        Notification::assertSentOnDemand(WelcomeMail::class);
    }

    public static function deniedLicenseAuthorities(): array
    {
        $cases = [];
        foreach (['self', 'control'] as $management) {
            foreach (['deny_only', 'second_group_deny', 'inactive_definition', 'missing_definition', 'suspended_membership'] as $mode) {
                $cases[$management.'_'.$mode] = [$management, $mode];
            }
        }

        return $cases;
    }

    #[DataProvider('deniedLicenseAuthorities')]
    public function test_actual_http_license_routes_respect_effective_denial_and_definition_lifecycle(string $management, string $mode): void
    {
        config(['control_onboarding.management' => 'self']);
        $user = $this->activate();
        $context = $this->mfa($user);
        config(['control_onboarding.management' => $management]);
        $permission = $management === 'control' ? 'core.apps.manage' : 'core.licenses.activate';
        $membership = DB::table('memberships')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->sole();
        $roleId = DB::table('membership_roles')->where('organisation_id', $this->organisation)->where('membership_id', $membership->id)->value('role_id');
        DB::table('role_permissions')->where('organisation_id', $this->organisation)->where('role_id', $roleId)->delete();
        DB::table('role_permissions')->insert(['organisation_id' => $this->organisation, 'role_id' => $roleId, 'permission' => $permission, 'effect' => $mode === 'deny_only' ? 'DENY' : 'ALLOW']);
        if ($mode === 'second_group_deny') {
            $second = DB::table('organisation_roles')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation, 'name' => 'Synthetic deny group', 'status' => 'active']);
            DB::table('membership_roles')->insert(['organisation_id' => $this->organisation, 'membership_id' => $membership->id, 'role_id' => $second]);
            DB::table('role_permissions')->insert(['organisation_id' => $this->organisation, 'role_id' => $second, 'permission' => $permission, 'effect' => 'DENY']);
        } elseif ($mode === 'inactive_definition') {
            DB::table('permission_definitions')->where('permission_key', $permission)->update(['status' => 'inactive']);
        } elseif ($mode === 'missing_definition') {
            DB::table('permission_definitions')->where('permission_key', $permission)->delete();
        } elseif ($mode === 'suspended_membership') {
            DB::table('memberships')->where('id', $membership->id)->update(['status' => 'suspended']);
        }
        $auditCount = DB::table('mutation_audit')->count();
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertNotFound();
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement())])->assertStatus($management === 'control' ? 403 : 404);
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $this->assertSame($auditCount, DB::table('mutation_audit')->count());
    }

    public function test_license_write_denial_preserves_authorized_own_status_without_reopening_settings(): void
    {
        $user = $this->activate();
        $context = $this->mfa($user);
        DB::table('role_permissions')->where('organisation_id', $this->organisation)->where('permission', 'core.licenses.activate')->update(['effect' => 'DENY']);
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('canUpload', false);
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement())])->assertNotFound();
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'pending_license']);
        $this->assertFalse(DB::table('organisation_roles')->where('system_type', 'tenant_super_admin')->exists());
    }

    public function test_license_recovery_requires_actual_accepted_original_provenance_and_live_contact_link(): void
    {
        $user = $this->activate();
        $context = $this->mfa($user);
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $before = DB::table('control_onboardings')->where('organisation_id', $this->organisation)->sole();
        DB::table('control_onboardings')->where('id', $before->id)->update(['status' => 'pending', 'accepted_at' => null]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('canUpload', false);
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement())])->assertNotFound();
        DB::table('control_onboardings')->where('id', $before->id)->update(['status' => $before->status, 'accepted_at' => $before->accepted_at]);
        DB::table('contact_account_links')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->update(['status' => 'revoked']);
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement())])->assertNotFound();
        $this->assertDatabaseCount('verified_control_licenses', 0);
        $this->assertFalse(DB::table('organisation_roles')->where('system_type', 'tenant_super_admin')->exists());
    }

    public function test_proven_super_admin_recovers_only_license_after_expiry_without_original_ceiling(): void
    {
        $user = $this->activate();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(OriginalOwnerBootstrap::class)->initialize($user, $this->organisation);
        $role = DB::table('organisation_roles')->where('organisation_id', $this->organisation)->where('system_type', 'tenant_super_admin')->sole();
        $this->assertDatabaseHas('identity_access_receipts', ['organisation_id' => $this->organisation, 'operation' => OriginalOwnerBootstrap::CONSUMED, 'resource_public_id' => $role->public_id]);
        DB::table('delegation_limits')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->where('permission', 'core.licenses.activate')->delete();
        $this->travel(49)->hours();
        $member = DB::table('memberships')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->sole();
        $this->assertFalse(app(GroupPermissions::class)->explain($this->organisation, (int) $member->id, 'core.apps.manage')['allowed']);
        $context = $this->mfa($user);
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('license.status', 'expired')->assertJsonPath('canUpload', true);
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement(['revision' => 2]))])->assertCreated();
        $this->assertDatabaseHas('verified_control_licenses', ['organisation_id' => $this->organisation, 'revision' => 2]);
        $this->assertSame($role->id, DB::table('organisation_roles')->where('organisation_id', $this->organisation)->where('system_type', 'tenant_super_admin')->sole()->id);
    }

    public function test_consumed_owner_provenance_never_restores_license_authority_after_assignment_removal(): void
    {
        $user = $this->activate();
        app(VerifiedLicenses::class)->receiveFromControl($this->entitlement());
        app(OriginalOwnerBootstrap::class)->initialize($user, $this->organisation);
        $role = DB::table('organisation_roles')->where('organisation_id', $this->organisation)->where('system_type', 'tenant_super_admin')->sole();
        $member = DB::table('memberships')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->sole();
        // Deliberately remove current assignment in this synthetic database; this does not bypass the production last-admin guard.
        DB::table('membership_roles')->where('organisation_id', $this->organisation)->where('membership_id', $member->id)->where('role_id', $role->id)->delete();
        $this->assertTrue(DB::table('role_permissions')->where('organisation_id', $this->organisation)->where('permission', 'core.licenses.activate')->where('effect', 'ALLOW')->exists());
        $this->assertTrue(DB::table('delegation_limits')->where('organisation_id', $this->organisation)->where('user_id', $user->id)->where('permission', 'core.licenses.activate')->exists());
        $context = $this->mfa($user);
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('canUpload', false);
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement(['revision' => 2]))])->assertNotFound();
        $this->assertDatabaseHas('verified_control_licenses', ['organisation_id' => $this->organisation, 'revision' => 1]);
        app(OriginalOwnerBootstrap::class)->initialize($user, $this->organisation);
        $this->assertFalse(DB::table('membership_roles')->where('organisation_id', $this->organisation)->where('membership_id', $member->id)->where('role_id', $role->id)->exists());
    }

    public function test_actual_http_can_renew_expired_license_with_current_authority_and_mfa(): void
    {
        $user = $this->activate();
        app(VerifiedLicenses::class)->importForTenant($this->mfa($user), $this->organisation, $this->bundle($this->entitlement()));
        $this->travel(49)->hours();
        $this->actingAs($user)->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement(['revision' => 2]))])->assertForbidden();
        $this->assertDatabaseHas('verified_control_licenses', ['organisation_id' => $this->organisation, 'revision' => 1]);
        $context = $this->mfa($user);
        $this->actingAs($user)->withSession([PrivilegedMfa::SESSION_KEY => ['user_id' => $user->id, 'configuration' => $context->mfaConfiguration, 'verified_at' => $context->mfaVerifiedAt]]);
        $this->getJson('/organisations/'.$this->organisation.'/onboarding')->assertOk()->assertJsonPath('license.status', 'expired');
        $this->postJson('/organisations/'.$this->organisation.'/license', ['bundle' => $this->bundle($this->entitlement(['revision' => 2]))])->assertCreated()->assertJsonPath('revision', 2);
        $this->assertDatabaseHas('verified_control_licenses', ['organisation_id' => $this->organisation, 'revision' => 2]);
        $this->assertDatabaseHas('organisations', ['id' => $this->organisation, 'status' => 'active']);
    }
}
