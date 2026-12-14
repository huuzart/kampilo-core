<?php

namespace App\Http\Middleware;

use App\Tenancy\TestTenantHosts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CanonicalHost
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $root = self::configuredRootUrl();
        if ($root === null) {
            return $this->refused(503);
        }
        // Use the actual Host header. Forwarded hosts require a separately proven proxy policy.
        $rawHost = $request->headers->get('host');
        if (! is_string($rawHost) || strlen($rawHost) > 260
            || preg_match('/\A(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([0-9]{1,5}))?\z/i', $rawHost, $parts) !== 1
            || (isset($parts[2]) && ((int) $parts[2] < 1 || (int) $parts[2] > 65535))
        ) {
            return $this->refused(400);
        }

        $host = strtolower($parts[1]);
        if ($host !== parse_url($root, PHP_URL_HOST)) {
            // Unknown host cannot become a tenant merely because DNS points at this server.
            if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || (isset($parts[2]) && $parts[2] !== '443')
                || $request->is('install', 'install/*', 'api/v1/instance/*', 'welcome/*', 'invitations/*')) {
                return $this->refused(400);
            }
            $selected = app(TestTenantHosts::class)->organisation($host);
            if ($selected === null) {
                return $this->refused(400);
            }
            $request->attributes->set('kampilo.host_organisation_id', $selected);
        }

        return $next($request);
    }

    public static function configuredRootUrl(): ?string
    {
        $root = config('app.url');
        if (! is_string($root) || $root === '' || strlen($root) > 2048 || preg_match('/[\x00-\x20\x7f]/', $root) === 1) {
            return null;
        }
        $parts = parse_url($root);
        if (! is_array($parts) || array_diff(array_keys($parts), ['scheme', 'host', 'port', 'path']) !== []
            || ! is_string($parts['scheme'] ?? null) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || ! is_string($parts['host'] ?? null) || $parts['host'] === '') {
            return null;
        }
        $host = strtolower($parts['host']);
        $address = str_starts_with($host, '[') && str_ends_with($host, ']') ? substr($host, 1, -1) : $host;
        $ipv6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        if (($ipv6 && $host !== '['.$address.']')
            || (! $ipv6 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false)
            || (isset($parts['port']) && $parts['port'] < 1)) {
            return null;
        }
        $path = $parts['path'] ?? '';
        if ($path !== '' && ! str_starts_with($path, '/')) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').rtrim($path, '/');
    }

    private function refused(int $status): Response
    {
        return new Response('Deze omgeving is niet beschikbaar voor dit verzoek.', $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
