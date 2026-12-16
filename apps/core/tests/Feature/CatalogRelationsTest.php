<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\User;
use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class CatalogRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sibling_labels_are_directional_and_share_one_active_relationship(): void
    {
        $this->withoutVite();
        $organisation = Organisation::query()->create(['name' => 'Vereniging familietest']);
        $actor = User::factory()->create(['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => now()]);
        $membership = DB::table('memberships')->insertGetId([
            'organisation_id' => $organisation->id, 'public_id' => (string) Str::uuid(), 'user_id' => $actor->id,
            'status' => 'active', 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = DB::table('organisation_roles')->insertGetId([
            'organisation_id' => $organisation->id, 'public_id' => (string) Str::uuid(), 'name' => 'Relaties beheren',
            'type' => 'custom', 'status' => 'active', 'version' => 1, 'is_protected' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('membership_roles')->insert([
            'organisation_id' => $organisation->id, 'membership_id' => $membership, 'role_id' => $role,
        ]);
        app(CentralPermissionRegistry::class)->synchronize();
        foreach (['view', 'create', 'relations.manage'] as $permission) {
            DB::table('role_permissions')->insert([
                'organisation_id' => $organisation->id, 'role_id' => $role, 'permission' => 'core.contacts.'.$permission, 'effect' => 'ALLOW',
            ]);
        }
        $this->actingAs($actor)->withSession([PrivilegedMfa::SESSION_KEY => [
            'user_id' => $actor->id, 'configuration' => app(PrivilegedMfa::class)->configuration($actor), 'verified_at' => now()->timestamp,
        ]]);

        $base = '/organisations/'.$organisation->id;
        $catalog = $base.'/contact-catalog';
        $ids = [];
        foreach (['Robin', 'Kim', 'Sam', 'Noa'] as $name) {
            $this->post($catalog.'/name-only', [
                'kind' => 'person', 'firstName' => $name, 'lastName' => 'Voorbeeld', 'locale' => 'nl',
                'idempotencyKey' => (string) Str::uuid(),
            ])->assertRedirect();
            $ids[$name] = DB::table('contacts')->where('organisation_id', $organisation->id)->where('first_name', $name)->value('public_id');
            $this->assertIsString($ids[$name]);
        }

        $source = $ids['Kim'];
        foreach (['Robin' => ['brother', 'Broer'], 'Sam' => ['sister', 'Zus'], 'Noa' => ['sibling', 'Broer of zus']] as $name => [$type, $label]) {
            $target = $ids[$name];
            $input = ['type' => $type, 'targetContactId' => $target, 'idempotencyKey' => (string) Str::uuid()];
            $this->post($catalog.'/'.$source.'/relations', $input)->assertRedirect($base.'/contacts/'.$source.'?section=relations');
            $relation = DB::table('contact_relations')->where('organisation_id', $organisation->id)->where('type', $type)->sole();

            $this->get($base.'/contacts/'.$source.'?section=relations')->assertInertia(fn (Assert $page) => $page
                ->component('contacts/catalog-show')->where('relations', fn ($relations) => collect($relations)->contains(
                    fn ($item) => $item['id'] === $relation->public_id && $item['label'] === $label && $item['otherContact']['id'] === $target,
                )));
            $this->get($base.'/contacts/'.$target.'?section=relations')->assertInertia(fn (Assert $page) => $page
                ->has('relations', 1)->where('relations.0.id', $relation->public_id)
                ->where('relations.0.label', 'Broer of zus')->where('relations.0.otherContact.id', $source));
            $this->postJson($catalog.'/'.$target.'/relations', [
                'type' => 'sister', 'targetContactId' => $source, 'idempotencyKey' => (string) Str::uuid(),
            ])->assertUnprocessable()->assertJsonValidationErrors('contact');
        }
        $this->assertDatabaseCount('contact_relations', 3);
    }
}
