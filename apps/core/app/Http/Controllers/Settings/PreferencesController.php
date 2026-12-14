<?php

namespace App\Http\Controllers\Settings;

use App\Models\User;
use App\Tenancy\OrganisationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PreferencesController
{
    public function show(Request $request, OrganisationAccess $access): Response|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        if ($request->query() !== []) {
            throw ValidationException::withMessages(['preferences' => 'Dit overzicht toont alleen je eigen beschikbare meldingsvoorkeuren.']);
        }
        $organisations = [];
        foreach ($access->organisations($actor) as $organisation) {
            if (($organisation['status'] ?? 'active') !== 'active') {
                continue;
            }
            $context = $access->resolve($actor, $organisation['id']);
            if (! $context->allows('core.notifications.read')) {
                continue;
            }
            $organisations[] = [
                'id' => $context->id, 'name' => $context->name,
                'href' => '/organisations/'.$context->id.'/notification-preferences',
            ];
        }
        $data = [
            'organisationPreferences' => $organisations,
            'push' => ['available' => false, 'enabled' => false, 'code' => 'WEB_PUSH_NOT_IMPLEMENTED'],
        ];

        return $request->expectsJson() ? response()->json(['data' => $data]) : Inertia::render('settings/preferences', $data);
    }
}
