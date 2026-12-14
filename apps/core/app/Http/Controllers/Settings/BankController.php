<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class BankController
{
    public function show(Request $request): Response|JsonResponse
    {
        if ($request->query() !== []) {
            throw ValidationException::withMessages(['bank' => 'Er is nog geen bankcapability geïnstalleerd.']);
        }
        $capability = ['available' => false, 'scope' => 'organisation', 'code' => 'BANK_CAPABILITY_NOT_INSTALLED'];

        return $request->expectsJson() ? response()->json(['data' => $capability]) : Inertia::render('settings/bank', ['capability' => $capability]);
    }
}
