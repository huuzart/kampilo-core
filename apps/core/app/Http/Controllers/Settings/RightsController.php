<?php

namespace App\Http\Controllers\Settings;

use App\Accounts\AccountRights;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class RightsController
{
    public function show(Request $request, AccountRights $rights): Response|JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        if ($request->query() !== []) {
            throw ValidationException::withMessages(['rights' => 'Dit overzicht toont alleen je eigen actuele organisatierechten.']);
        }
        $data = ['organisationAccess' => $rights->forUser($actor)];

        return $request->expectsJson() ? response()->json(['data' => $data]) : Inertia::render('settings/rights', $data);
    }
}
