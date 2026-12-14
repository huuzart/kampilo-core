<?php

namespace App\Http\Controllers;

use App\Installation\BootstrapFailure;
use App\Installation\InstallationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class InstallationController
{
    public function __construct(private readonly InstallationService $installation) {}

    public function show(): Response
    {
        return Inertia::render('install/index', ['installation' => $this->installation->status()]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            if (array_diff(array_keys($request->all()), ['_token', 'bootstrap_secret', 'name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'password', 'password_confirmation']) !== []
                || ! is_string($request->input('bootstrap_secret'))) {
                throw new BootstrapFailure('input_not_allowed');
            }
            $this->installation->install($request->string('bootstrap_secret')->toString(), $request->only([
                'name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'password', 'password_confirmation',
            ]));

            return redirect()->route('login')->with('status', 'Core geïnstalleerd. Verifieer je e-mailadres en stel MFA in vóór beheer.');
        } catch (ValidationException $error) {
            return redirect('/install')->withErrors($error->errors())->withInput($this->safeInput($request));
        } catch (\Throwable) {
            return redirect('/install')->withErrors([
                'bootstrap_secret' => 'Installatie kan niet worden gestart. Controleer de lokale voorbereiding.',
            ])->withInput($this->safeInput($request));
        }
    }

    /** @return array<string, string> */
    private function safeInput(Request $request): array
    {
        $safe = [];
        foreach (['name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $safe[$field] = mb_substr($value, 0, match ($field) {
                    'name', 'first_name', 'address_city' => 120, 'address_street' => 160, 'address_number', 'address_postal_code' => 30, 'address_country' => 80, 'phone' => 40, default => 254
                });
            }
        }

        return $safe;
    }
}
