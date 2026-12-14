<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CanonicalHost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class DemoRequestController extends Controller
{
    public function index(Request $request): Response
    {
        if (is_string($request->attributes->get('kampilo.host_organisation_id'))) {
            return redirect($request->user() === null ? '/login' : '/dashboard');
        }

        return Inertia::render('demo/request', [
            'demoAccepted' => $request->session()->get('demoAccepted', false),
            'testEnvironment' => config('control_onboarding.production') !== true,
        ])->toResponse($request);
    }

    public function store(Request $request): Response
    {
        abort_if(array_diff(array_keys($request->all()), ['_token', 'request_id', 'name', 'organisation', 'email', 'phone', 'website']) !== [], 422);
        $input = $request->validate(['request_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f\x7f]/'], 'organisation' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f\x7f]/'], 'email' => ['required', 'email:rfc', 'max:255'], 'phone' => ['required', 'string', 'max:40', 'regex:/^\+?[0-9][0-9() .\/-]{6,36}[0-9]$/D'], 'website' => ['sometimes', 'nullable', 'string', 'max:0']]);
        $key = $input['request_id'];
        unset($input['request_id']);
        try {
            $controlOrigin = config('control_onboarding.origin');
            $expected = config('control_onboarding.core_origin');
            abort_unless(is_string($expected) && $expected === CanonicalHost::configuredRootUrl()
                && is_string($controlOrigin) && $controlOrigin !== $expected && strlen($controlOrigin) <= 261
                && preg_match('~\Ahttps://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z~D', $controlOrigin) === 1,
                503, 'demo_service_unavailable');
            $response = Http::acceptJson()->asJson()->withHeaders(['Idempotency-Key' => $key])->connectTimeout(2)->timeout(5)->withoutRedirecting()->post($controlOrigin.'/api/v1/demo-requests', $input);
            abort_unless(strlen($response->body()) <= 4096 && $response->successful() && $response->json('accepted') === true, 503, 'demo_service_unavailable');
        } catch (Throwable) {
            if ($request->is('api/*')) {
                abort(503, 'demo_service_unavailable');
            }
            throw ValidationException::withMessages(['request' => 'De aanvraag kon nog niet worden bevestigd. Je mag opnieuw proberen; dezelfde aanvraag wordt niet dubbel opgeslagen.']);
        }
        if ($request->is('api/*')) {
            return response()->json(['accepted' => true], 202)->header('Cache-Control', 'private, no-store');
        }

        return redirect('/')->with('demoAccepted', true);
    }
}
