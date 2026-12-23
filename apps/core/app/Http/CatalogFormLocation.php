<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CatalogFormLocation
{
    public function read(string $organisation, ?string $contact, string $operation): string
    {
        abort_unless(Str::isUuid($organisation) && ($contact === null || Str::isUuid($contact)), 404);
        $base = '/organisations/'.$organisation.'/contacts';
        if ($contact === null) {
            return $base;
        }
        $section = match (true) {
            str_starts_with($operation, 'address-') => 'addresses',
            str_starts_with($operation, 'relation-'), in_array($operation, ['related-create', 'branch-parent'], true) => 'relations',
            default => null,
        };

        return $base.'/'.$contact.($section === null ? '' : '?section='.$section);
    }

    public function saved(Request $request, string $organisation, string $contact, string $operation): string
    {
        $target = $this->read($organisation, $contact, $operation);
        $source = $this->validation($request);
        if ($operation === 'create') {
            return str_contains($source, '?') ? $target.'?returnTo='.rawurlencode($source) : $target;
        }
        if ($contact !== $request->route('resource')) {
            return $target;
        }

        // A saved or removed address may no longer be present on the same detail page.
        parse_str((string) parse_url($source, PHP_URL_QUERY), $context);
        $keep = ['returnTo'];
        if (str_ends_with($target, '?section=relations')) {
            $keep[] = 'relationCursor';
        } elseif (str_ends_with($target, '?section=addresses')) {
            $keep[] = 'addressCursor';
        }
        $query = http_build_query(array_intersect_key($context, array_flip($keep)));

        return $target.($query === '' ? '' : (str_contains($target, '?') ? '&' : '?').$query);
    }

    public function validation(Request $request): string
    {
        $organisation = $request->route('organisation');
        $contact = $request->route('resource');
        $operation = $request->route('operation');
        abort_unless($request->routeIs('catalog.web.*') && is_string($organisation) && ($contact === null || is_string($contact)) && is_string($operation), 404);
        $target = $this->read($organisation, $contact, $operation);
        // Private pages suppress Referer. The explicit navigation hint is subject to the same checks.
        $referer = $request->header('X-Kampilo-Catalog-Location') ?? $request->header('Referer');
        if (! is_string($referer) || strlen($referer) > 8192 || preg_match('/[\x00-\x20\x7f\\\\]/', $referer)) {
            return $target;
        }
        $source = parse_url($referer);
        if (! is_array($source) || isset($source['user']) || isset($source['pass']) || ($source['path'] ?? null) !== parse_url($target, PHP_URL_PATH)
            || ($source['scheme'] ?? '') !== $request->getScheme() || ($source['host'] ?? '') !== $request->getHost()
            || ($source['port'] ?? (($source['scheme'] ?? '') === 'https' ? 443 : 80)) !== $request->getPort()) {
            return $target;
        }
        if ($contact === null) {
            $list = $target.(isset($source['query']) ? '?'.$source['query'] : '');

            return strlen($list) <= 2048 && $this->catalogueReturn($list, $organisation) ? $list : $target;
        }
        parse_str($source['query'] ?? '', $query);
        $context = array_intersect_key($query, array_flip(['address', 'addressCursor', 'relationCursor', 'returnTo']));
        if (isset($context['address'], $context['addressCursor']) || Validator::make($context, [
            'address' => ['sometimes', 'uuid'],
            'addressCursor' => ['sometimes', 'string', 'max:2048'],
            'relationCursor' => ['sometimes', 'string', 'max:2048'],
            'returnTo' => ['sometimes', 'string', 'max:2048'],
        ])->fails()) {
            return $target;
        }
        if (isset($context['returnTo']) && (! is_string($context['returnTo']) || ! $this->catalogueReturn($context['returnTo'], $organisation))) {
            unset($context['returnTo']);
        }

        // Cursor authenticity and contact ownership are checked again by the read operation.
        return $target.($context === [] ? '' : (str_contains($target, '?') ? '&' : '?').http_build_query($context));
    }

    private function catalogueReturn(string $value, string $organisation): bool
    {
        $base = '/organisations/'.$organisation.'/contacts';
        if (! str_starts_with($value, $base) || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            return false;
        }
        $parts = parse_url($value);
        if (! is_array($parts) || ($parts['path'] ?? null) !== $base || isset($parts['fragment'])) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);

        return array_diff(array_keys($query), ['search', 'kind', 'status', 'quality', 'cursor']) === [] && ! Validator::make($query, [
            'search' => ['sometimes', 'string', 'max:100'],
            'kind' => ['sometimes', 'in:person,company,branch'],
            'quality' => ['sometimes', 'in:duplicate,incomplete'],
            'status' => ['sometimes', 'in:active,archived,all'],
            'cursor' => ['sometimes', 'string', 'max:2048'],
        ])->fails();
    }
}
