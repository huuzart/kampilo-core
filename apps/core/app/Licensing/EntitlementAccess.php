<?php

namespace App\Licensing;

use Illuminate\Support\Facades\DB;

final class EntitlementAccess
{
    public function __construct(private VerifiedLicenses $licenses) {}

    public function allows(string $organisationId, string $appId): bool
    {
        // Signed revocation or invalid refresh must never fall back to fixture rights.
        if (DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->exists()) {
            return $appId === 'core' ? $this->licenses->organisationAllowed($organisationId) : $this->licenses->appAllowed($organisationId, $appId);
        }
        $fixture = DB::table('organisation_entitlements')->where('organisation_id', $organisationId)->where('app_id', $appId)->first();

        return $fixture !== null && $fixture->source === 'test_fixture' && $fixture->status === 'active'
            && app()->environment(['local', 'testing']) && $fixture->valid_until !== null && now()->lt($fixture->valid_until);
    }

    public function source(string $organisationId, string $appId): ?string
    {
        return DB::table('verified_control_licenses')->where('organisation_id', $organisationId)->exists() ? 'signed_control'
            : DB::table('organisation_entitlements')->where('organisation_id', $organisationId)->where('app_id', $appId)->value('source');
    }
}
