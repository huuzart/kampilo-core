<?php

namespace Tests\Feature;

use App\Models\CoreAccessToken;
use App\Models\Organisation;
use App\Models\User;
use App\Security\PrivilegedMfa;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

final class PrivacyRecoveryTest extends PrivacyDrillCase
{
    private const NAME = ['firstName' => 'Proef', 'lastName' => 'Deelnemer', 'locale' => 'nl'];
    private const EMAIL = 'drill@example.test';
    private const STREET = 'Proeflaan';

    public function test_a_selective_restore_requires_replaying_erasure_and_suspension_before_reopening(): void
    {
        $managerB = User::factory()->withTwoFactor()->create()->refresh();
        $coach = User::factory()->create()->refresh();
        $permissions = ['core.contacts.view', 'core.contacts.create', 'core.contacts.edit',
            'core.contacts.addresses.manage', 'core.users.suspend'];
        $this->enrol($this->a, $this->manager, 'Beheer A', $permissions);
        $this->enrol($this->b, $managerB, 'Beheer B', $permissions);
        $member = $this->enrol($this->a, $coach, 'Begeleiding A', ['core.contacts.view']);
        $this->enrol($this->b, $coach, 'Begeleiding B', ['core.contacts.view']);
        $headers = $this->readerHeaders($coach);

        // A and B have separate records with matching contact details. Only A requested erasure.
        [$contact, $address] = $this->participant($this->a, $this->manager);
        [$other, $otherAddress] = $this->participant($this->b, $managerB);
        $a = '/organisations/'.$this->a->id.'/contact-catalog/'.$contact;
        $b = '/organisations/'.$this->b->id.'/contact-catalog/'.$other;
        $status = '/organisations/'.$this->a->id.'/employees/'.$member->public_id.'/status';
        $this->actingAs($coach)->get($a)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('contact.email', self::EMAIL)->where('addresses.0.id', $address));
        $this->getJson('/api/v1'.$a, $headers)->assertOk()->assertJsonPath('addresses.0.street', self::STREET);
        $this->getJson('/api/v1'.$b, $headers)->assertUnauthorized();
        $this->manageAs($managerB);
        $this->deleteJson($a.'/addresses/'.$address, $this->command())->assertNotFound();
        $this->deleteJson($b.'/addresses/'.$address, $this->command())->assertNotFound();
        $this->postJson($status, $this->command() + ['status' => 'suspended'])->assertNotFound();

        // Copy only the affected synthetic rows in memory. Keep the instruction identifiers
        // outside the snapshot, independent of email, person name and mutable role labels.
        $scope = ['organisation_id' => $this->a->id];
        $snapshot = Crypt::encryptString(json_encode([
            'contact' => DB::table('contacts')->where($scope)->where('public_id', $contact)
                ->sole(['email', 'phone', 'version', 'updated_at']),
            'address' => DB::table('contact_addresses')->where($scope)->where('public_id', $address)->sole(),
            'membership' => DB::table('memberships')->where($scope)->where('id', $member->id)
                ->sole(['status', 'version', 'updated_at']),
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($this->manager)->withSession([PrivilegedMfa::SESSION_KEY => null]);
        $this->deleteJson($a.'/addresses/'.$address, $this->command())->assertForbidden();
        $this->assertDatabaseHas('contact_addresses', $scope + ['public_id' => $address]);

        foreach (['original', 'recovery'] as $phase) {
            if ($phase === 'recovery') {
                $saved = json_decode(Crypt::decryptString($snapshot), true, 8, JSON_THROW_ON_ERROR);
                $this->assertSame($this->a->id, $saved['address']['organisation_id']);
                $this->assertSame($address, $saved['address']['public_id']);
                DB::transaction(function () use ($scope, $contact, $member, $saved): void {
                    $this->assertSame(1, DB::table('contacts')->where($scope)
                        ->where('public_id', $contact)->update($saved['contact']));
                    DB::table('contact_addresses')->insert($saved['address']);
                    $this->assertSame(1, DB::table('memberships')->where($scope)
                        ->where('id', $member->id)->update($saved['membership']));
                });
            }

            // Demonstrate the stale state before replay. No user request is served in this gap.
            $this->assertDatabaseHas('memberships', $scope + ['id' => $member->id, 'status' => 'active']);
            $this->assertDatabaseHas('contacts', $scope + ['public_id' => $contact, 'email' => self::EMAIL]);
            $this->assertDatabaseHas('contact_addresses', $scope + ['public_id' => $address, 'street' => self::STREET]);

            // Fresh commands prevent older idempotency receipts from skipping the recovery work.
            $this->manageAs($this->manager);
            $this->postJson($status, $this->command() + ['status' => 'suspended'])->assertRedirect();
            $this->deleteJson($a.'/addresses/'.$address, $this->command())->assertRedirect();
            $this->patchJson($a, $this->command() + self::NAME + ['email' => null, 'phone' => null])->assertRedirect();

            $this->assertDatabaseHas('memberships', $scope + ['id' => $member->id, 'status' => 'suspended']);
            $this->assertDatabaseMissing('contact_addresses', $scope + ['public_id' => $address]);
            $this->assertDatabaseHas('contacts', $scope + [
                'public_id' => $contact, 'email' => null, 'phone' => null, 'address_street' => null,
            ]);
            $this->get($a)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('contact.email', null)->where('contact.phone', null)
                ->where('counts.addresses', 0)->has('addresses', 0));
            $this->getJson($a.'?address='.$address)->assertNotFound();

            // The token is still within its lifetime, and the same user still belongs to B.
            $this->actingAs($coach)->getJson($a)->assertNotFound();
            $this->getJson('/api/v1'.$a, $headers)->assertNotFound();
            $this->get($b)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('contact.email', self::EMAIL)->where('addresses.0.id', $otherAddress)
                ->where('addresses.0.street', self::STREET));
        }

        foreach (['core.catalog.address_delete' => $address, 'core.catalog.update' => $contact,
            'core.access.employees.status' => $member->public_id] as $operation => $resource) {
            $audit = DB::table('mutation_audit')->where($scope)->where('operation', $operation)
                ->where('resource_id', $resource)->where('actor_id', $this->manager->id)->get();
            $this->assertCount(2, $audit);
            $this->assertCount(2, $audit->pluck('request_id')->unique());
            $this->assertStringNotContainsString(self::EMAIL, $audit->toJson());
            $this->assertStringNotContainsString(self::STREET, $audit->toJson());
        }
        $this->assertNoDelivery();
    }

    private function command(): array
    {
        return ['version' => 1, 'idempotencyKey' => (string) Str::uuid()];
    }

    /** @return array{string,string} */
    private function participant(Organisation $organisation, User $manager): array
    {
        $this->manageAs($manager);
        $url = '/organisations/'.$organisation->id.'/contact-catalog';
        $contact = $this->postJson($url, self::NAME + [
            'kind' => 'person', 'email' => self::EMAIL, 'phone' => '000000000',
            'idempotencyKey' => (string) Str::uuid(),
        ])->assertCreated()->json('id');
        $this->postJson($url.'/'.$contact.'/addresses', [
            'label' => 'Bezoek', 'purpose' => 'visit', 'street' => self::STREET, 'number' => '1',
            'postalCode' => '0000', 'city' => 'Proefstad', 'country' => 'BE',
            'idempotencyKey' => (string) Str::uuid(),
        ])->assertRedirect();
        $address = DB::table('contact_addresses')->where('organisation_id', $organisation->id)->sole();

        return [$contact, $address->public_id];
    }

    private function readerHeaders(User $coach): array
    {
        $client = (string) Str::uuid();
        $permissions = ['core.contacts.view'];
        DB::table('api_clients')->insert([
            'id' => $client, 'organisation_id' => $this->a->id, 'user_id' => $coach->id,
            'account_auth_version' => $coach->api_auth_version, 'name' => 'Proeflezer', 'status' => 'active',
            'permissions' => json_encode($permissions), 'expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $plain = Str::random(40);
        $token = new CoreAccessToken;
        $token->forceFill([
            'tokenable_type' => $coach->getMorphClass(), 'tokenable_id' => $coach->id, 'name' => 'Proeflezer',
            'token' => hash('sha256', $plain), 'abilities' => $permissions, 'expires_at' => now()->addHour(),
            'organisation_id' => $this->a->id, 'api_client_id' => $client,
        ])->save();

        return ['Authorization' => 'Bearer '.$token->id.'|'.$plain];
    }
}
