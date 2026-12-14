<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\OrganisationRole;
use App\Models\User;
use App\Security\CentralPermissionRegistry;
use App\Security\CorePermissions;
use App\Security\GroupPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\PermissionDefinition;
use Tests\TestCase;

class PermissionRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function definition(int $version = 1, string $status = 'active'): PermissionDefinition
    {
        return new PermissionDefinition('7bad067e-6761-44cc-9bbd-9303282a7771', 'rental', 'rental.bookings.view', 'Reservaties', 'Bekijken', 'Reservaties bekijken.', false, $status, $version);
    }

    public function test_registration_is_idempotent_and_preserves_grants_and_identifiers(): void
    {
        $registry = new CentralPermissionRegistry;
        $registry->register('rental', [$this->definition()]);
        $registry->register('rental', [$this->definition()]);
        $registry->synchronize();
        $registry->synchronize();
        $this->assertSame(1, DB::table('permission_definitions')->where('app_key', 'rental')->count());
        $org = Organisation::query()->create(['name' => 'Lifecycle']);
        $role = OrganisationRole::query()->create(['organisation_id' => $org->id, 'name' => 'Stored group']);
        DB::table('role_permissions')->insert(['organisation_id' => $org->id, 'role_id' => $role->id, 'permission' => 'rental.bookings.view', 'effect' => 'ALLOW']);
        $next = new CentralPermissionRegistry;
        $next->register('rental', [$this->definition(2, 'inactive')]);
        $next->synchronize();
        $this->assertSame($this->definition()->id, $next->definition('rental.bookings.view')->id);
        $this->assertSame('inactive', $next->definition('rental.bookings.view')->status);
        $this->assertNull($next->definition('invented.bookings.view'));
        $this->assertDatabaseHas('role_permissions', ['organisation_id' => $org->id, 'role_id' => $role->id, 'permission' => 'rental.bookings.view', 'effect' => 'ALLOW']);
        $restored = new CentralPermissionRegistry;
        $restored->register('rental', [$this->definition(3, 'active')]);
        $restored->synchronize();
        $this->assertSame($this->definition()->id, $restored->definition('rental.bookings.view')->id);
        $this->assertDatabaseHas('role_permissions', ['organisation_id' => $org->id, 'role_id' => $role->id, 'permission' => 'rental.bookings.view', 'effect' => 'ALLOW']);
    }

    public function test_unknown_database_permissions_are_not_trusted_and_key_reuse_is_rejected(): void
    {
        $registry = new CentralPermissionRegistry;
        $registry->register('rental', [$this->definition()]);
        $registry->synchronize();
        $other = new CentralPermissionRegistry;
        $this->assertNull($other->definition('rental.bookings.view'));
        $this->expectException(\LogicException::class);
        $registry->register('rental', [new PermissionDefinition('9bad067e-6761-44cc-9bbd-9303282a7771', 'rental', 'rental.bookings.view', 'Other', 'Other', 'Other')]);
    }

    public function test_metadata_change_requires_monotone_version(): void
    {
        $registry = new CentralPermissionRegistry;
        $registry->register('rental', [$this->definition()]);
        $registry->synchronize();
        $changed = new CentralPermissionRegistry;
        $changed->register('rental', [$this->definition(1, 'inactive')]);
        $this->expectException(\LogicException::class);
        $changed->synchronize();
    }

    public function test_allow_union_off_absence_deny_precedence_and_tenant_ownership(): void
    {
        $registry = new CentralPermissionRegistry;
        $registry->register('rental', [$this->definition()]);
        $registry->synchronize();
        $engine = new GroupPermissions($registry);
        $org = Organisation::query()->create(['name' => 'A']);
        $other = Organisation::query()->create(['name' => 'B']);
        $user = User::factory()->create();
        $member = Membership::query()->create(['organisation_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $a = OrganisationRole::query()->create(['organisation_id' => $org->id, 'name' => 'Verhuur', 'status' => 'active']);
        $b = OrganisationRole::query()->create(['organisation_id' => $org->id, 'name' => 'Ander', 'status' => 'active']);
        foreach ([$a, $b] as $role) {
            DB::table('organisation_roles')->where('id', $role->id)->update(['public_id' => (string) Str::uuid()]);
            DB::table('membership_roles')->insert(['organisation_id' => $org->id, 'membership_id' => $member->id, 'role_id' => $role->id]);
        }
        $this->assertFalse($engine->explain($org->id, $member->id, 'rental.bookings.view')['allowed']);
        DB::table('role_permissions')->insert(['organisation_id' => $org->id, 'role_id' => $a->id, 'permission' => 'rental.bookings.view', 'effect' => 'ALLOW']);
        $this->assertTrue($engine->explain($org->id, $member->id, 'rental.bookings.view')['allowed']);
        $this->assertFalse($engine->explain($other->id, $member->id, 'rental.bookings.view')['allowed']);
        DB::table('role_permissions')->insert(['organisation_id' => $org->id, 'role_id' => $b->id, 'permission' => 'rental.bookings.view', 'effect' => 'DENY']);
        $denied = $engine->explain($org->id, $member->id, 'rental.bookings.view');
        $this->assertFalse($denied['allowed']);
        $this->assertSame('explicit_deny', $denied['reason']);
        $this->assertCount(2, $denied['sources']);
        DB::table('role_permissions')->where('role_id', $b->id)->delete();
        $this->assertTrue($engine->explain($org->id, $member->id, 'rental.bookings.view')['allowed']);
        DB::table('permission_definitions')->update(['status' => 'deprecated']);
        $this->assertSame('permission_inactive', $engine->explain($org->id, $member->id, 'rental.bookings.view')['reason']);
    }

    public function test_removed_provider_declaration_keeps_storage_but_never_authorizes(): void
    {
        $registered = new CentralPermissionRegistry;
        $registered->register('rental', [$this->definition()]);
        $registered->synchronize();
        $absent = new CentralPermissionRegistry;
        $this->assertNull($absent->definition('rental.bookings.view'));
        $this->assertDatabaseHas('permission_definitions', ['id' => $this->definition()->id]);
        $this->assertSame([], $absent->definitions());
    }

    public function test_core_manifest_has_only_explicit_unique_stable_definitions(): void
    {
        $registry = new CentralPermissionRegistry;
        $registry->register('core', CorePermissions::definitions());
        $registry->synchronize();
        foreach (CorePermissions::ACCESS as $key) {
            $this->assertSame('active', $registry->definition($key)->status);
        }
        $this->assertNull($registry->definition('core.hidden.bypass'));
    }
}
