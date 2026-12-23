<?php

namespace Tests\Feature;

use App\Contacts\CatalogSchema;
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

    /** @return array{string,string,Organisation} */
    private function familyCatalog(): array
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
        foreach (['view', 'create', 'edit', 'relations.manage', 'lookup'] as $permission) {
            DB::table('role_permissions')->insert([
                'organisation_id' => $organisation->id, 'role_id' => $role, 'permission' => 'core.contacts.'.$permission, 'effect' => 'ALLOW',
            ]);
        }
        $this->actingAs($actor)->withSession([PrivilegedMfa::SESSION_KEY => [
            'user_id' => $actor->id, 'configuration' => app(PrivilegedMfa::class)->configuration($actor), 'verified_at' => now()->timestamp,
        ]]);

        $base = '/organisations/'.$organisation->id;
        $catalog = $base.'/contact-catalog';

        return [$base, $catalog, $organisation];
    }

    public function test_ordinary_browser_creation_without_recent_proof_stays_scoped_and_never_grants_access(): void
    {
        [, $catalog, $organisation] = $this->familyCatalog();
        $this->withSession([PrivilegedMfa::SESSION_KEY => null]);
        $person = ['kind' => 'person', 'firstName' => 'Vera', 'lastName' => 'Voorbeeld', 'locale' => 'nl'];
        $key = ['idempotencyKey' => (string) Str::uuid()];
        $id = $this->postJson($catalog, $person + $key)->assertCreated()->json('id');
        $this->postJson($catalog, $person + $key)->assertCreated()->assertExactJson(['id' => $id]);
        $this->assertDatabaseHas('contacts', ['organisation_id' => $organisation->id, 'public_id' => $id, 'email' => null, 'phone' => null]);
        $this->assertDatabaseCount('contact_addresses', 0);
        $this->assertDatabaseCount('contact_account_links', 0);
        $this->assertDatabaseCount('memberships', 1);
        $this->post($catalog.'/name-only', ['idempotencyKey' => (string) Str::uuid(), 'firstName' => 'Bo'] + $person)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($catalog, ['kind' => 'company', 'name' => 'Testgroep', 'locale' => 'nl', 'idempotencyKey' => (string) Str::uuid()])->assertCreated();
        $this->postJson($catalog, ['kind' => 'branch'] + $key)->assertForbidden();
        $this->patchJson($catalog.'/'.$id, ['firstName' => 'Anders'] + $key)->assertForbidden();
        $this->postJson($catalog.'/'.$id.'/related-contacts', $person + $key)->assertForbidden();
        $this->postJson($catalog.'/'.$id.'/archive', $key)->assertForbidden();
        $this->postJson($catalog, ['role' => 'owner'] + $person + $key)->assertUnprocessable();
        $this->assertDatabaseCount('contacts', 3);
    }

    public function test_contact_details_are_independent_and_supplied_values_are_validated(): void
    {
        [, $catalog] = $this->familyCatalog();
        $person = ['kind' => 'person', 'firstName' => 'Kit', 'lastName' => 'Voorbeeld', 'locale' => 'nl', 'idempotencyKey' => (string) Str::uuid()];
        $this->postJson($catalog, $person + ['phone' => 'abc', 'email' => 'bad', 'addressCity' => 'Gent'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'email', 'addressStreet', 'addressNumber', 'addressPostalCode', 'addressCountry']);
        $id = $this->postJson($catalog, $person + ['email' => 'kit@example.test', 'phone' => null])->assertCreated()->json('id');
        $this->patchJson($catalog.'/'.$id, ['firstName' => 'Kim', 'lastName' => 'Voorbeeld', 'locale' => 'nl', 'version' => 1,
            'phone' => '0123456789', 'idempotencyKey' => (string) Str::uuid()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contacts', ['public_id' => $id, 'first_name' => 'Kim', 'email' => 'kit@example.test', 'phone' => '0123456789']);
        $this->assertDatabaseCount('contact_addresses', 0);
        $this->postJson($catalog.'/'.$id.'/related-contacts', ['relationType' => 'brother', 'firstName' => 'Pim', 'phone' => '0123456789'] + $person)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contact_relations', 1);
    }

    public function test_personal_relations_reference_lists_both_directions_for_authorised_members_only(): void
    {
        [$base, , $organisation] = $this->familyCatalog();
        $path = $base.'/settings/person-relations';
        $this->get($base.'/settings')->assertInertia(fn (Assert $page) => $page->component('organisation-settings')
            ->where('cards.1.title', 'Basislijsten')->where('cards.1.actions.0.label', 'Persoonsrelaties')->where('cards.1.actions.0.href', $path));
        $this->get($path)->assertInertia(fn (Assert $page) => $page->component('organisation-settings')
            ->has('personalRelations', 9)
            ->where('personalRelations', fn ($items) => collect($items)->contains(fn ($item) => $item['label'] === 'Moeder' && $item['inverse'] === 'Kind')
                && collect($items)->contains(fn ($item) => $item['label'] === 'Broer' && $item['inverse'] === 'Broer of zus')));
        DB::table('role_permissions')->where('organisation_id', $organisation->id)->where('permission', 'core.contacts.relations.manage')->delete();
        $this->get($path)->assertForbidden();
    }

    public function test_filtered_contact_navigation_survives_saves_within_the_same_organisation_only(): void
    {
        [$base, $catalog] = $this->familyCatalog();
        $list = $base.'/contacts?search=Ola&kind=person&status=active&quality=incomplete';
        $profile = ['kind' => 'person', 'firstName' => 'Ola', 'lastName' => 'Voorbeeld', 'locale' => 'nl'];
        $response = $this->withHeader('X-Kampilo-Catalog-Location', url($list))->post(url($catalog.'/name-only'), $profile + ['idempotencyKey' => (string) Str::uuid()]);
        $person = DB::table('contacts')->where('first_name', 'Ola')->sole();
        $detail = $base.'/contacts/'.$person->public_id;
        $response->assertRedirect($detail.'?returnTo='.rawurlencode($list));
        $input = ['nameOnly' => true, 'relationType' => 'sister', 'idempotencyKey' => (string) Str::uuid(), 'firstName' => 'Jo'] + $profile;
        $path = $catalog.'/'.$person->public_id.'/related-contacts';
        $this->withHeader('X-Kampilo-Catalog-Location', url($detail).'?returnTo='.rawurlencode($list))->post(url($path), $input)
            ->assertRedirect($detail.'?section=relations&returnTo='.rawurlencode($list));
        $this->withHeader('X-Kampilo-Catalog-Location', 'https://other.invalid'.$detail.'?returnTo='.rawurlencode($list))
            ->post(url($path), $input)->assertRedirect($detail.'?section=relations');
        $this->withoutHeader('X-Kampilo-Catalog-Location');
        foreach (['/organisations/'.Str::uuid().'/contacts', 'https://other.invalid/', $list.'&unknown=1'] as $unsafe) {
            $this->from(url($detail).'?returnTo='.rawurlencode($unsafe))->post(url($path), $input)
                ->assertRedirect($detail.'?section=relations');
        }
    }

    public function test_name_only_relative_is_atomic_scoped_and_can_be_retried(): void
    {
        [$base, $catalog] = $this->familyCatalog();
        $profile = ['kind' => 'person', 'firstName' => 'Kit', 'lastName' => 'Voorbeeld', 'locale' => 'nl'];
        $this->post($catalog.'/name-only', $profile + ['idempotencyKey' => (string) Str::uuid()])->assertRedirect();
        $person = DB::table('contacts')->where('first_name', 'Kit')->sole();
        $path = $catalog.'/'.$person->public_id.'/related-contacts';
        $input = ['nameOnly' => true, 'relationType' => 'mother', 'firstName' => 'Evi', 'idempotencyKey' => (string) Str::uuid()] + $profile;
        $this->postJson($path, ['relationType' => 'employee'] + $input)->assertUnprocessable();
        $this->postJson($path, ['lastName' => ''] + $input)->assertUnprocessable();
        $this->postJson($path, ['phone' => '0412345678'] + $input)->assertUnprocessable();
        $this->assertDatabaseMissing('contacts', ['first_name' => 'Evi']);
        foreach ([1, 2] as $attempt) {
            $this->post($path, $input)->assertRedirect($base.'/contacts/'.$person->public_id.'?section=relations');
        }
        $relative = DB::table('contacts')->where('organisation_id', $person->organisation_id)->where('first_name', 'Evi')->sole();
        $this->assertNull($relative->email);
        $this->assertNull($relative->phone);
        $lookup = $catalog.'/lookup?search=Evi';
        $this->getJson($lookup)->assertOk()->assertJsonMissingPath('contacts.activeRoles');
        $this->getJson($lookup.'&relatedTo='.$person->public_id)->assertOk()
            ->assertJsonPath('contacts.activeRoles.0.contactId', $relative->public_id)
            ->assertJsonPath('contacts.activeRoles.0.type', 'mother');
        $this->getJson($catalog.'/lookup?search=Kit&relatedTo='.$relative->public_id)->assertOk()
            ->assertJsonPath('contacts.activeRoles.0.contactId', $person->public_id);
        $this->getJson($lookup.'&relatedTo='.Str::uuid())->assertNotFound();
        $this->assertDatabaseCount('contact_relations', 1);
        $this->assertDatabaseHas('contact_relations', ['source_contact_id' => $person->id, 'target_contact_id' => $relative->id, 'type' => 'mother']);
    }

    public function test_sibling_labels_are_directional_and_share_one_active_relationship(): void
    {
        [$base, $catalog, $organisation] = $this->familyCatalog();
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

    public function test_company_numbers_are_optional_scoped_to_company_details_and_preserved_on_partial_updates(): void
    {
        [$base, $catalog, $organisation] = $this->familyCatalog();
        $newKey = static fn (): array => ['idempotencyKey' => (string) Str::uuid()];
        $company = ['kind' => 'company', 'name' => 'Testbedrijf', 'locale' => 'nl'];
        $numbers = ['companyNumber' => '0123.456.789', 'vatNumber' => 'BE 0123 456 789'];
        $input = $newKey() + $company + $numbers;
        $id = $this->postJson($catalog, $input)->assertCreated()->json('id');
        $this->postJson($catalog, $input)->assertCreated()->assertExactJson(['id' => $id]);
        $contactId = DB::table('contacts')->where('public_id', $id)->value('id');
        (new CatalogSchema)->upCompanyNumbers();
        $this->assertDatabaseHas('contact_company_numbers', [
            'organisation_id' => $organisation->id, 'contact_id' => $contactId,
            'company_number' => $numbers['companyNumber'], 'vat_number' => $numbers['vatNumber'],
        ]);
        $path = $base.'/contacts/'.$id;
        $this->get($path)->assertInertia(fn (Assert $page) => $page->component('contacts/catalog-show')
            ->where('contact.companyNumber', $numbers['companyNumber'])->where('contact.vatNumber', $numbers['vatNumber']));
        $this->get($base.'/contacts?kind=company')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.data.0.id', $id)->missing('contacts.data.0.companyNumber')->missing('contacts.data.0.vatNumber'));
        $this->getJson($catalog.'/lookup?kind=company')->assertOk()->assertJsonPath('contacts.data.0.id', $id)
            ->assertJsonMissingPath('contacts.data.0.companyNumber')->assertJsonMissingPath('contacts.data.0.vatNumber');

        $edit = ['name' => 'Testbedrijf', 'locale' => 'nl'];
        $this->patchJson($catalog.'/'.$id, $newKey() + $edit + ['version' => 1, 'vatNumber' => 'NL123456789B01'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('contact.companyNumber', $numbers['companyNumber'])->where('contact.vatNumber', 'NL123456789B01'));
        $this->patchJson($catalog.'/'.$id, $newKey() + $edit + ['version' => 2, 'companyNumber' => null])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('contact.companyNumber', null)->where('contact.vatNumber', 'NL123456789B01'));

        $this->postJson($catalog, $newKey() + $company + ['companyNumber' => str_repeat('7', 41), 'vatNumber' => '<invalid>'])
            ->assertUnprocessable()->assertJsonValidationErrors(['companyNumber', 'vatNumber']);
        $this->postJson($catalog, $newKey() + $numbers + ['kind' => 'person', 'firstName' => 'Jan', 'lastName' => 'Test', 'locale' => 'nl'])
            ->assertUnprocessable();
        $this->postJson($catalog, $newKey() + $numbers + ['kind' => 'branch', 'name' => 'Filiaal', 'parentContactId' => $id, 'locale' => 'nl'])
            ->assertUnprocessable();
        DB::table('role_permissions')->where('organisation_id', $organisation->id)->where('permission', 'core.contacts.view')->delete();
        $this->get($path)->assertForbidden();
    }

    public function test_overview_counts_contacts_not_address_hits_and_filters_by_reachability_and_company_numbers(): void
    {
        [$base, $catalog, $organisation] = $this->familyCatalog();
        $create = fn (array $fields) => $this->postJson($catalog, $fields + [
            'idempotencyKey' => (string) Str::uuid(), 'locale' => 'nl',
        ])->assertCreated()->json('id');
        $person = ['kind' => 'person', 'lastName' => 'Familie'];
        $shared = ['email' => 'family@example.test'];
        $create($person + ['firstName' => 'Iris'] + $shared);
        $create($person + ['firstName' => 'Jan'] + $shared);
        $create($person + ['firstName' => 'iris', 'phone' => '0123456789']);
        $create($person + ['firstName' => 'Tom', 'addressStreet' => 'Dreef', 'addressNumber' => '1',
            'addressCity' => 'Testdorp', 'addressPostalCode' => '3000', 'addressCountry' => 'BE']);
        $owner = $create($person + ['firstName' => 'Bo']);
        DB::table('contact_addresses')->insert([
            'organisation_id' => $organisation->id, 'contact_id' => DB::table('contacts')->where('public_id', $owner)->value('id'),
            'public_id' => (string) Str::uuid(), 'label' => 'Werk', 'purpose' => 'visit', 'street' => 'Weg', 'city' => 'Dorpje',
        ]);
        $company = ['kind' => 'company'];
        $noNumber = $create($company + ['name' => 'Zonder nummer'] + $shared);
        $create($company + ['name' => 'Eerste', 'companyNumber' => '0123.456.789'] + $shared);
        $create($company + ['name' => 'Tweede', 'vatNumber' => 'BE 0123 456 789'] + $shared);
        $create($company + ['name' => 'Zonder e-mail en adres', 'vatNumber' => 'BE9876543210']);

        $list = $base.'/contacts';
        $this->get($list)->assertInertia(fn (Assert $page) => $page->component('contacts/catalog-index')
            ->where('contacts.totals.total', 9)->where('contacts.totals.duplicate', 4)->where('contacts.totals.incomplete', 3));
        $this->get($list.'?quality=incomplete&kind=person')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 5)->has('contacts.data', 1)->where('contacts.data.0.firstName', 'iris')
            ->where('contacts.data.0.isIncomplete', true)->where('contacts.data.0.isDuplicate', true));
        $this->get($list.'?quality=incomplete&kind=company')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 4)->has('contacts.data', 2)->where('contacts.data.0.id', $noNumber)
            ->where('contacts.data.0.missingNumbers', true)->where('contacts.data.1.missingNumbers', false));
        $this->get($list.'?quality=duplicate&kind=company')->assertInertia(fn (Assert $page) => $page
            ->has('contacts.data', 2)->where('contacts.totals.duplicate', 2));
        $this->get($list.'?search=Testdorp')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 1)->where('contacts.totals.incomplete', 0)
            ->has('contacts.data', 2)->where('contacts.data.0.resultType', 'address'));
        $this->get($list.'?search=Dorpje')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 1)->where('contacts.totals.incomplete', 0)->has('contacts.data', 1));
        $this->get($list.'?search=Eerste&quality=duplicate')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 1)->where('contacts.totals.duplicate', 1)->has('contacts.data', 1));
        $this->getJson($catalog.'/lookup?quality=incomplete')->assertUnprocessable();
        $this->getJson($catalog.'/lookup')->assertOk()->assertJsonMissingPath('contacts.totals')->assertJsonMissingPath('contacts.data.0.isIncomplete');
        $this->getJson($list.'?quality=other')->assertUnprocessable();
        $this->patchJson($catalog.'/'.$noNumber, ['name' => 'Zonder nummer', 'companyNumber' => '0200000022',
            'version' => 1, 'locale' => 'nl', 'idempotencyKey' => (string) Str::uuid()])->assertRedirect();
        $this->get($list.'?quality=incomplete')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.incomplete', 2)->has('contacts.data', 2));
    }

    public function test_overview_totals_and_possible_duplicates_respect_organisation_status_and_cursor_scope(): void
    {
        [$base, , $organisation] = $this->familyCatalog();
        $other = Organisation::query()->create(['name' => 'Andere organisatie']);
        $add = static function (string $org, string $first, bool $archived = false): void {
            $id = DB::table('contacts')->insertGetId([
                'organisation_id' => $org, 'public_id' => (string) Str::uuid7(), 'first_name' => $first,
                'last_name' => 'De Test', 'locale' => 'nl', 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('contact_profiles')->insert([
                'organisation_id' => $org, 'contact_id' => $id, 'kind' => 'person', 'archived_at' => $archived ? now() : null,
            ]);
        };
        foreach (range(1, 25) as $index) {
            $add($organisation->id, 'Persoon '.$index);
        }
        $add($organisation->id, 'Persoon 1');
        $add($other->id, 'Persoon 2');
        $add($organisation->id, 'Persoon 3', true);
        $list = $base.'/contacts';
        $first = $this->get($list.'?quality=incomplete')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 26)->where('contacts.totals.incomplete', 26)->where('contacts.totals.duplicate', 2)
            ->has('contacts.data', 24));
        $cursor = rawurlencode($first->inertiaProps('contacts.nextCursor'));
        $this->get($list.'?quality=incomplete&cursor='.$cursor)->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 26)->where('contacts.nextCursor', null)->has('contacts.data', 2));
        $this->getJson($list.'?quality=duplicate&cursor='.$cursor)->assertUnprocessable();
        $this->get($list.'?quality=duplicate&status=all')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 27)->where('contacts.totals.duplicate', 4)->has('contacts.data', 4));
        $this->get($list.'?quality=duplicate&status=archived')->assertInertia(fn (Assert $page) => $page
            ->where('contacts.totals.total', 1)->where('contacts.totals.duplicate', 0)->has('contacts.data', 0));
    }
}
