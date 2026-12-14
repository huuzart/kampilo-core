<?php

namespace App\Http\Controllers;

use App\Contacts\OwnContactProfile;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;

final class OwnContactProfileController extends Controller
{
    public function show(Request $request, OwnContactProfile $service): Response
    {
        abort_unless($request->all() === [], 422);
        $props = $service->show($this->context($request));
        $response = $request->expectsJson() || $request->is('api/*') ? response()->json($props) : Inertia::render('contacts/profile', $props)->toResponse($request);
        $response->headers->set('ETag', '"'.$props['contact']['version'].'"');

        return $response;
    }

    public function update(Request $request, OwnContactProfile $service): Response
    {
        $input = array_diff_key($request->request->all(), ! $request->is('api/*') ? ['_token' => true] : []);
        if ($request->is('api/*')) {
            abort_unless($request->hasHeader('If-Match'), 428);
            abort_unless($request->header('If-Match') === '"'.($input['version'] ?? '').'"', 412);
        }
        $props = $service->update($this->context($request), $input, $request);

        return $request->expectsJson() || $request->is('api/*') ? response()->json($props)->header('ETag', '"'.$props['contact']['version'].'"') : redirect()->to($props['submitUrl']);
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 404);

        return $context;
    }
}
