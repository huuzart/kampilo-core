<?php

use App\Http\Controllers\OrganisationOnboardingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:6,1'])->group(function (): void {
    Route::get('organisations/create', [OrganisationOnboardingController::class, 'create'])->name('organisations.create');
    Route::post('organisations', [OrganisationOnboardingController::class, 'store'])->name('organisations.store');
});
