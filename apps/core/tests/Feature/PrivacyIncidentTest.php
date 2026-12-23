<?php

namespace Tests\Feature;

use App\Models\OrganisationRole;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PrivacyIncidentTest extends PrivacyDrillCase
{
    public function test_a_misdirected_link_is_contained_for_the_wrong_club_and_for_an_already_open_session(): void
    {
        $this->enrol($this->a, $this->manager, 'Uitgever A', ['core.invitations.manage']);
        $outsider = User::factory()->withTwoFactor()->create()->refresh();
        $this->enrol($this->b, $outsider, 'Uitgever B', ['core.invitations.manage']);
        $intended = User::factory()->create(['email' => 'recipient@example.test'])->refresh();
        $role = OrganisationRole::query()->create([
            'organisation_id' => $this->a->id, 'name' => 'Proefrol A', 'status' => 'active',
        ]);
        $this->manageAs($this->manager);
        $invitations = '/organisations/'.$this->a->id.'/invitations';
        $this->postJson($invitations, [
            'roleId' => $role->id, 'email' => $intended->email,
            'expiresInHours' => 24, 'idempotencyKey' => (string) Str::uuid(),
        ])->assertRedirect($invitations);
        $id = DB::table('organisation_invitations')->where('organisation_id', $this->a->id)->sole()->id;
        $delivery = DB::table('identity_invitation_deliveries')->where('invitation_id', $id)->sole();
        $link = Crypt::decryptString($delivery->encrypted_url);
        $accept = '/invitations/'.$id.'/accept';

        // Simulate forwarding the genuine link to B. The redirect removes the signed query
        // before any content is rendered. A manager of B may neither view nor revoke it.
        $this->manageAs($outsider);
        $this->get($link)->assertStatus(303)->assertRedirect($accept)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->getJson($accept)->assertNotFound()->assertDontSee($this->a->name)->assertDontSee($intended->email);
        $this->postJson($accept)->assertNotFound();
        $this->deleteJson('/organisations/'.$this->b->id.'/invitations/'.$id)->assertNotFound();
        $this->assertDatabaseHas('organisation_invitations', ['id' => $id, 'status' => 'pending']);

        // Positive control and an existing browser proof retained outside the manager's session.
        $this->actingAs($intended)->get($link)->assertStatus(303);
        $this->getJson($accept)->assertOk()->assertJsonPath('invitation.organisation.id', $this->a->id)
            ->assertHeader('Cache-Control', 'no-store, private');
        $proof = session()->get('core.invitation_acceptance');
        $this->assertArrayHasKey($id, $proof);

        $this->travel(2)->minutes();
        $this->manageAs($this->manager);
        $this->deleteJson($invitations.'/'.$id)->assertRedirect($invitations);
        $this->assertDatabaseHas('organisation_invitations', ['id' => $id, 'status' => 'revoked']);
        $this->assertDatabaseHas('identity_invitation_deliveries', [
            'invitation_id' => $id, 'status' => 'suppressed', 'encrypted_url' => null,
        ]);

        // The signed URL is still within its lifetime. Both the old proof and reopening
        // the original link must fail to return content or create a membership.
        $this->actingAs($intended)->withSession(['core.invitation_acceptance' => $proof]);
        $this->getJson($accept)->assertNotFound()->assertDontSee($this->a->name);
        $this->postJson($accept)->assertNotFound();
        $this->get($link)->assertStatus(303);
        $this->getJson($accept)->assertNotFound();
        $this->postJson($accept)->assertNotFound();
        foreach ([$intended, $outsider] as $user) {
            $this->assertDatabaseMissing('memberships', ['organisation_id' => $this->a->id, 'user_id' => $user->id]);
        }
        $this->actingAs($outsider)->getJson(route('organisations.show', $this->b->id))->assertOk();

        $events = DB::table('mutation_audit')->where('organisation_id', $this->a->id)
            ->where('resource_id', $id)->whereIn('operation', ['core.invitations.issue', 'core.invitations.revoke'])
            ->orderBy('resource_version')->get();
        $this->assertSame(['core.invitations.issue', 'core.invitations.revoke'], $events->pluck('operation')->all());
        $this->assertSame(120, strtotime($events[1]->created_at) - strtotime($events[0]->created_at));
        $this->assertSame([$this->manager->id], $events->pluck('actor_id')->unique()->values()->all());
        $this->assertStringNotContainsString($intended->email, $events->toJson());
        $this->assertStringNotContainsString('signature=', $events->toJson());
        $this->assertNoDelivery();
    }
}
