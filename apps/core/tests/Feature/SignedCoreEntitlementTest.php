<?php

namespace Tests\Feature;

use App\Apps\InstalledApps;
use App\Contacts\ContactInvitations;
use App\Contacts\ContactService;
use App\Licensing\EntitlementAccess;
use App\Models\Organisation;
use App\Models\User;
use App\Security\TenantSuperAdmins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ControlledTenantOwnerFixture;
use Tests\TestCase;

final class SignedCoreEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private ControlledTenantOwnerFixture $fixture;

    private User $owner;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = User::factory()->create(['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()]);
        $this->fixture = new ControlledTenantOwnerFixture;
        $this->organisation = $this->fixture->create($this->owner, 'Actual signed Core kernel entitlement')['organisation'];
        // Deliberately leave a valid synthetic grant: no invalid signed row may fall back to it.
        DB::table('organisation_entitlements')->insert(['organisation_id' => $this->organisation->id, 'app_id' => 'core', 'source' => 'test_fixture', 'status' => 'active', 'valid_until' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->close();
        }
        parent::tearDown();
    }

    private function invitation(): array
    {
        $context = new ExecutionContext($this->owner->id, $this->organisation->id, (string) Str::uuid7());
        $service = app(ContactService::class);
        $contact = $service->mutate($context, 'create', null, ['firstName' => 'Signed', 'lastName' => 'Recipient', 'email' => 'signed-recipient@example.test', 'phone' => '+32000000000', 'addressStreet' => 'Synthetic', 'addressNumber' => '1', 'addressPostalCode' => '1000', 'addressCity' => 'Brussel', 'addressCountry' => 'Belgie', 'locale' => 'nl', 'idempotencyKey' => (string) Str::uuid7()], $this->fixture->request($this->owner));
        $service->mutate($context, 'invitations', $contact['id'], ['loginEmail' => 'signed-recipient@example.test', 'groupIds' => [], 'version' => 1, 'idempotencyKey' => (string) Str::uuid7()], $this->fixture->request($this->owner));
        $invitation = DB::table('contact_invitations')->where('organisation_id', $this->organisation->id)->sole();
        $url = Crypt::decryptString(DB::table('contact_invitation_deliveries')->where('invitation_id', $invitation->id)->value('encrypted_url'));

        return [$invitation, $url];
    }

    private function snapshot(): array
    {
        $data = [];
        foreach (['users', 'memberships', 'membership_roles', 'organisation_roles', 'role_permissions', 'delegation_limits', 'contacts', 'contact_account_links', 'contact_group_assignments', 'contact_invitations', 'contact_invitation_deliveries', 'identity_access_receipts', 'mutation_audit', 'api_clients', 'personal_access_tokens'] as $table) {
            $data[$table] = DB::table($table)->get()->toJson();
        }

        return $data;
    }

    private function refused(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected current signed entitlement refusal');
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }

    public static function validScopes(): array
    {
        return [['literal'], ['all_approved']];
    }

    #[DataProvider('validScopes')]
    public function test_actual_signed_core_license_allows_contact_proof_without_core_business_app(string $scope): void
    {
        if ($scope === 'all_approved') {
            $this->fixture->renew($this->organisation->id, [], 'active', ['app_scope' => 'all_approved']);
        }
        $access = app(EntitlementAccess::class);
        $this->assertTrue($access->allows($this->organisation->id, 'core'));
        $this->assertFalse(app(InstalledApps::class)->has('core'));
        DB::table('organisation_entitlements')->insert(['organisation_id' => $this->organisation->id, 'app_id' => 'kampilo.unapproved', 'source' => 'test_fixture', 'status' => 'active', 'valid_until' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($access->allows($this->organisation->id, 'kampilo.unapproved'));
        [$invitation, $url] = $this->invitation();
        $before = $this->snapshot();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $preview = app(ContactInvitations::class)->preview($invitation->id, Request::create($url));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame('signed-recipient@example.test', $preview['email']);
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:from|join)\s+["\x60]?users\b/i', $query['query']);
        }
        $this->assertSame($before, $this->snapshot());
        $user = app(ContactInvitations::class)->accept($invitation->id, Request::create($url, 'POST'), ['token' => '', 'password' => 'Chosen-Synthetic-Password-87', 'password_confirmation' => 'Chosen-Synthetic-Password-87'], null);
        $member = DB::table('memberships')->where('organisation_id', $this->organisation->id)->where('user_id', $user->id)->sole();
        $this->assertSame('active', $member->status);
        $this->assertDatabaseHas('contact_account_links', ['organisation_id' => $this->organisation->id, 'contact_id' => $member->contact_id, 'user_id' => $user->id, 'source' => 'accepted_contact_invitation', 'status' => 'active']);
        $this->assertFalse(app(TenantSuperAdmins::class)->isSuperAdmin($this->organisation->id, (int) $member->contact_id));
        $this->assertNull($user->phone);
        $this->assertNull($user->address_street);
    }

    public static function invalidLicenses(): array
    {
        return [['revoked'], ['expired'], ['tampered'], ['wrong_subject'], ['wrong_instance'], ['wrong_row_license'], ['wrong_row_revision']];
    }

    #[DataProvider('invalidLicenses')]
    public function test_signed_license_refusal_never_uses_fixture_or_creates_link_membership_credentials(string $change): void
    {
        if ($change === 'expired') {
            $this->fixture->renew($this->organisation->id, [], 'active', ['expires_at' => now()->addMinute()->timestamp, 'grace_until' => now()->addMinutes(2)->timestamp]);
        }
        [$invitation, $url] = $this->invitation();
        $row = DB::table('verified_control_licenses')->where('organisation_id', $this->organisation->id);
        if ($change === 'revoked') {
            $this->fixture->renew($this->organisation->id, [], 'revoked');
        } elseif ($change === 'expired') {
            $this->travel(3)->minutes();
        } elseif ($change === 'tampered') {
            $row->update(['signed_document' => 'tampered']);
        } elseif ($change === 'wrong_instance') {
            DB::table('system_installations')->where('id', 1)->update(['instance_id' => (string) Str::uuid7()]);
        } elseif ($change === 'wrong_subject') {
            $other = $this->fixture->create($this->owner, 'Other signed subject')['organisation'];
            $row->update(['signed_document' => DB::table('verified_control_licenses')->where('organisation_id', $other->id)->value('signed_document')]);
        } elseif ($change === 'wrong_row_license') {
            $row->update(['license_id' => (string) Str::uuid7()]);
        } else {
            $row->increment('revision');
        }
        $before = $this->snapshot();
        $this->assertFalse(app(EntitlementAccess::class)->allows($this->organisation->id, 'core'));
        $this->refused(404, fn () => app(ContactInvitations::class)->preview($invitation->id, Request::create($url)));
        $this->refused(404, fn () => app(ContactInvitations::class)->accept($invitation->id, Request::create($url, 'POST'), ['token' => '', 'password' => 'Chosen-Synthetic-Password-87', 'password_confirmation' => 'Chosen-Synthetic-Password-87'], null));
        $this->assertSame($before, $this->snapshot());
    }
}
