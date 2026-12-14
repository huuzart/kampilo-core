<?php

namespace App\Http\Controllers;

use App\Identity\Access\PermissionCatalogue;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class PermissionCatalogueController extends Controller
{
    public function index(Request $request, string $organisation, PermissionCatalogue $catalogue): Response
    {
        abort_if($request->request->all() !== [], 422);
        abort_if(array_diff(array_keys($request->query()), ['cursor', 'search', 'appKey', 'groupId', 'availability']) !== [], 422);
        $input = $request->validate([
            'cursor' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100'],
            'appKey' => ['nullable', 'string', 'max:100', 'regex:/\A[a-z][a-z0-9]*(?:[.-][a-z][a-z0-9]*)*\z/D'],
            'groupId' => ['nullable', 'uuid'], 'availability' => ['nullable', 'in:all,active,unavailable'],
        ]);
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation'), ...$catalogue->listing($context, $input['cursor'] ?? null, $input['search'] ?? '', $input['appKey'] ?? null, $input['groupId'] ?? null, $input['availability'] ?? 'all')];
        $response = $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))
            ? response()->json($props) : Inertia::render('permission-catalogue', $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
