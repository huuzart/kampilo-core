<?php

use App\Http\Controllers\ConfirmPrivilegedMfaController;
use App\Http\Controllers\Settings\BankController;
use App\Http\Controllers\Settings\PreferencesController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RightsController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->middleware(RequirePassword::using(null, 900))->name('profile.update');
});

Route::middleware(['auth', 'identity.ready'])->group(function () {
    Route::get('settings/mfa/confirm', [ConfirmPrivilegedMfaController::class, 'show'])->name('core.mfa.show');
    Route::post('settings/mfa/confirm', [ConfirmPrivilegedMfaController::class, 'store'])->middleware('throttle:core-mfa')->name('core.mfa.store');

    Route::get('settings/preferences', [PreferencesController::class, 'show'])->name('preferences.edit');
    Route::get('settings/rights', [RightsController::class, 'show'])->name('rights.edit');
    Route::get('settings/bank', [BankController::class, 'show'])->name('bank.edit');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
