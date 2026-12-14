<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Security\AccountSecurityChanges;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($request->expectsJson()) {
            if ($request->query() !== []) {
                throw ValidationException::withMessages(['profile' => 'Dit accountprofiel heeft geen gebruikersselector of filters.']);
            }

            return $this->jsonProfile($user);
        }

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // These contact details are returned only to their authenticated owner.
            'profile' => $this->profile($user),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $values = $request->validated();
        $save = function (User $account) use ($values): User {
            $account->fill($values);
            if ($account->isDirty('email')) {
                $account->email_verified_at = null;
            }
            $account->save();

            return $account;
        };
        $user = app(AccountSecurityChanges::class)->preserveAdministrators(
            $user, 'email', fn (User $fresh): bool => $values['email'] !== $fresh->email, $save,
        );
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        if ($request->expectsJson()) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);

            return $this->jsonProfile($user);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return $user->only(['name', 'first_name', 'email', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country', 'phone', 'profile_incomplete']);
    }

    private function jsonProfile(User $user): JsonResponse
    {
        return response()->json([
            'data' => $this->profile($user),
            'meta' => ['email_verified' => $user->hasVerifiedEmail()],
        ]);
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
