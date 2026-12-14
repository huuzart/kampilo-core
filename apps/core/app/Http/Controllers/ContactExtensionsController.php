<?php

namespace App\Http\Controllers;

use App\Contacts\ContactExtensions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Kampilo\Contracts\ExecutionContext;

final class ContactExtensionsController extends Controller
{
    public function show(Request $request, ContactExtensions $extensions, string $organisation, string $resource, string $extension): JsonResponse
    {
        abort_if($request->all() !== [], 422);
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext && $context->organisationId === $organisation, 403);

        return response()->json($extensions->read($context, $resource, $extension))->header('Cache-Control', 'private, no-store');
    }
}
