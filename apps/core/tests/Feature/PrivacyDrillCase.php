<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\OrganisationRole;
use App\Models\User;
use App\Security\CentralPermissionRegistry;
use App\Security\PrivilegedMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

abstract class PrivacyDrillCase extends TestCase
{
    use RefreshDatabase;

    protected Organisation $a;
    protected Organisation $b;
    protected User $manager;

    // Check the destination before RefreshDatabase can run its first migration.
    protected function beforeRefreshingDatabase(): void
    {
        $driver = config('database.default');
        $db = config('database.connections.'.$driver);
        $memory = $driver === 'sqlite' && $db['database'] === ':memory:';
        $ci = $driver === 'mysql' && getenv('CI') === 'true' && getenv('GITHUB_ACTIONS') === 'true'
            && $db['host'] === '127.0.0.1' && (string) $db['port'] === '3306' && empty($db['unix_socket'])
            && $db['username'] === 'kampilo_ci' && $db['database'] === 'kampilo_ci_core';
        $this->assertTrue(app()->environment('testing') && empty($db['url']) && ($ci || $memory),
            'Privacy drills require a disposable test database.');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false]);
        Mail::fake();
        Notification::fake();
        $this->freezeSecond();
        app(CentralPermissionRegistry::class)->synchronize();
        $this->a = Organisation::query()->create(['name' => 'Proefvereniging A']);
        $this->b = Organisation::query()->create(['name' => 'Proefvereniging B']);
        $this->manager = User::factory()->withTwoFactor()->create()->refresh();
    }

    protected function assertNoDelivery(): void
    {
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
    }

    protected function manageAs(User $actor): void
    {
        $this->actingAs($actor)->withSession([PrivilegedMfa::SESSION_KEY => [
            'user_id' => $actor->id, 'verified_at' => now()->timestamp,
            'configuration' => app(PrivilegedMfa::class)->configuration($actor),
        ]]);
    }

    /** @param list<string> $permissions */
    protected function enrol(Organisation $organisation, User $actor, string $name, array $permissions): Membership
    {
        $member = Membership::query()->create([
            'organisation_id' => $organisation->id, 'user_id' => $actor->id, 'status' => 'active',
        ]);
        $role = OrganisationRole::query()->create([
            'organisation_id' => $organisation->id, 'name' => $name, 'status' => 'active',
        ]);
        DB::table('membership_roles')->insert([
            'organisation_id' => $organisation->id, 'membership_id' => $member->id, 'role_id' => $role->id,
        ]);
        foreach ($permissions as $permission) {
            DB::table('role_permissions')->insert([
                'organisation_id' => $organisation->id, 'role_id' => $role->id,
                'permission' => $permission, 'effect' => 'ALLOW',
            ]);
        }

        return $member->refresh();
    }
}
