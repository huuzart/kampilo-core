<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

/** Explicit temporary manual adapter for the test instance; not ownership/SSL verification. */
final class TestTenantHosts
{
    /** @return array<string,string> */
    private function configured(): array
    {
        $suffix = config('test_tenant_hosts.suffix');
        if (! is_string($suffix) || ! str_contains($suffix, '.') || ! filter_var($suffix, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return [];
        }
        $bytes = config('test_tenant_hosts.bindings');
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 16384) {
            return [];
        }
        try {
            $input = json_decode($bytes, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        if (! is_array($input) || array_diff(array_keys($input), ['instance_id', 'hosts']) !== []
            || ! is_string($input['instance_id'] ?? null) || ! Str::isUuid($input['instance_id'])
            || ! is_array($input['hosts'] ?? null) || count($input['hosts']) > 50) {
            return [];
        }
        foreach ($input['hosts'] as $host => $id) {
            if (! is_string($host) || preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'.preg_quote($suffix, '/').'\z/D', $host) !== 1
                || in_array(explode('.', $host)[0], ['www', 'api', 'ctrl', 'admin', 'domains', 'mail', 'dev', 'test'], true)
                || ! is_string($id) || ! Str::isUuid($id)) {
                return [];
            }
        }
        $installed = DB::table('system_installations')->where('id', 1)->where('state', 'installed')->value('instance_id');

        return is_string($installed) && hash_equals($installed, $input['instance_id']) ? $input['hosts'] : [];
    }

    public function organisation(string $hostname): ?string
    {
        $id = $this->configured()[$hostname] ?? null;

        return $id !== null && DB::table('organisations')->where('id', $id)->where('status', 'active')->exists() ? $id : null;
    }

    public function workspace(string $organisation): ?string
    {
        foreach ($this->configured() as $hostname => $id) {
            if ($id === $organisation && DB::table('organisations')->where('id', $id)->where('status', 'active')->exists()) {
                return 'https://'.$hostname.'/organisations/'.$id;
            }
        }

        return null;
    }
}
