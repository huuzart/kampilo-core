<?php

namespace Tests\Support;

use App\Contacts\ContactInvitations;
use App\Contacts\ContactService;
use App\Identity\AccountActivation;
use App\Licensing\VerifiedLicenses;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use App\Organisations\ControlOnboarding;
use App\Security\PrivilegedMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;

/** Synthetic proof through the actual signed provisioning, license and accepted welcome boundaries. */
final class ControlledTenantOwnerFixture
{
    private string $instance;

    private string $private;

    private string $public;

    /** @var list<string> */
    private array $organisationIds = [];

    public function __construct()
    {
        abort_unless(app()->environment('testing'), 403);
        Notification::fake();
        $this->instance = (string) Str::uuid7();
        DB::table('system_installations')->where('id', 1)->update(['state' => 'installed', 'instance_id' => $this->instance]);
        $keys = sodium_crypto_sign_keypair();
        $this->private = tempnam(sys_get_temp_dir(), 'k2-owner-test-private-');
        $this->public = tempnam(sys_get_temp_dir(), 'k2-owner-test-public-');
        file_put_contents($this->private, sodium_crypto_sign_secretkey($keys));
        file_put_contents($this->public, sodium_crypto_sign_publickey($keys));
        config(['control_licenses.key_id' => 'current-owner-fixture', 'control_licenses.public_key_path' => $this->public]);
    }

    /** @param list<string> $apps @return array{organisation:Organisation,membership:Membership} */
    public function create(User $actor, string $name, array $apps = []): array
    {
        $organisationId = (string) Str::uuid7();
        $this->organisationIds[] = $organisationId;
        $profile = ['address_street' => 'Synthetic', 'address_number' => '1', 'address_postal_code' => '1000', 'address_city' => 'Brussel', 'address_country' => 'Belgie', 'email' => 'tenant@example.invalid', 'phone' => '+32000000000'];
        $document = ['document_type' => 'provision_organisation_admin', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $organisationId, 'organisation_name' => $name,
            'organisation_profile' => [...$profile, 'company_number' => null], 'administrator' => [...$profile, 'first_name' => 'Recorded', 'name' => 'Original responsible', 'email' => $actor->email],
            'command_id' => (string) Str::uuid7(), 'issued_at' => now()->timestamp, 'valid_until' => now()->addHour()->timestamp];
        $result = app(ControlOnboarding::class)->provision(\Tests\Support\SignedFixture::issue($document, $this->private, 'current-owner-fixture'));
        $this->renew($organisationId, $apps);
        parse_str((string) parse_url($result['activation_url'], PHP_URL_QUERY), $query);
        app(AccountActivation::class)->accept($result['activation_id'], ['token' => $query['token']], $actor);

        return ['organisation' => Organisation::query()->whereKey($organisationId)->firstOrFail(), 'membership' => Membership::query()->where('organisation_id', $organisationId)->where('user_id', $actor->id)->firstOrFail()];
    }

    /**
     * @param  list<string>  $apps
     * @param  array{app_scope?:string,expires_at?:int,grace_until?:int}  $override
     */
    public function renew(string $organisationId, array $apps = [], string $status = 'active', array $override = []): void
    {
        abort_if(array_diff(array_keys($override), ['app_scope', 'expires_at', 'grace_until']) !== [], 422);
        $previous = DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->first();
        $document = ['document_type' => 'entitlement', 'instance_id' => $this->instance, 'environment' => 'testing', 'organisation_id' => $organisationId,
            'license_id' => $previous?->license_id ?? (string) Str::uuid7(), 'revision' => (int) ($previous?->revision ?? 0) + 1, 'status' => $status, 'apps' => $apps,
            'issued_at' => now()->timestamp, 'expires_at' => now()->addDays(20)->timestamp, 'grace_until' => now()->addDays(21)->timestamp];
        app(VerifiedLicenses::class)->receiveFromControl(\Tests\Support\SignedFixture::issue(array_replace($document, $override), $this->private, 'current-owner-fixture'));
    }

    /** @return list<string> */
    public function organisations(): array
    {
        return $this->organisationIds;
    }

    public function publicKeyPath(): string
    {
        return $this->public;
    }

    public function request(User $actor): Request
    {
        $request = Request::create('/synthetic-owner-proof');
        $request->setUserResolver(fn () => $actor);
        $request->setLaravelSession(app('session')->driver('array'));
        app(PrivilegedMfa::class)->record($request, $actor);

        return $request;
    }

    /** Actual signed recipient acceptance; issuing a fixture invitation alone never creates membership. */
    public function addMember(User $issuer, Organisation $organisation, User $recipient): Membership
    {
        $context = new ExecutionContext($issuer->id, $organisation->id, (string) Str::uuid7());
        $service = app(ContactService::class);
        $contact = $service->mutate($context, 'create', null, ['firstName' => 'Explicit', 'lastName' => 'Second contact', 'email' => $recipient->email, 'phone' => '+32000000000',
            'addressStreet' => 'Synthetic', 'addressNumber' => '1', 'addressPostalCode' => '1000', 'addressCity' => 'Brussel', 'addressCountry' => 'Belgie', 'locale' => 'nl', 'idempotencyKey' => (string) Str::uuid7()], $this->request($issuer));
        $service->mutate($context, 'invitations', $contact['id'], ['loginEmail' => $recipient->email, 'groupIds' => [], 'version' => 1, 'idempotencyKey' => (string) Str::uuid7()], $this->request($issuer));
        $invitation = DB::table('contact_invitations')->where('organisation_id', $organisation->id)->where('email', $recipient->email)->sole();
        $delivery = DB::table('contact_invitation_deliveries')->where('organisation_id', $organisation->id)->where('invitation_id', $invitation->id)->sole();
        app(ContactInvitations::class)->accept($invitation->id, Request::create(Crypt::decryptString($delivery->encrypted_url), 'POST'), ['token' => ''], $recipient);

        return Membership::query()->where('organisation_id', $organisation->id)->where('user_id', $recipient->id)->firstOrFail();
    }

    public function close(): void
    {
        @unlink($this->private);
        @unlink($this->public);
    }
}
