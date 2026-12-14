<?php

namespace Tests;

use App\Security\AccessPolicy;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

// Composer dev autoload only. No test provider is registered by the application.
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->runningUnitTests() || PHP_SAPI !== 'cli') {
            throw new \LogicException('Expected an isolated test process');
        }
        $this->app->instance(AccessPolicy::class, new class implements AccessPolicy
        {
            public function organisationAllowed(string $organisationId): bool
            {
                return DB::table('organisations')->where('id', $organisationId)->where('status', 'active')->exists();
            }

            public function allows(string $organisationId, string $appId): bool
            {
                return $this->source($organisationId, $appId) !== null;
            }

            public function source(string $organisationId, string $appId): ?string
            {
                return DB::table('organisation_entitlements')
                    ->where('organisation_id', $organisationId)->where('app_id', $appId)
                    ->where('source', 'test_fixture')->where('status', 'active')
                    ->where('valid_until', '>', now())->exists() ? 'test_fixture' : null;
            }
        });
    }
}
