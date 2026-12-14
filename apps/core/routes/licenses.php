<?php

use App\Http\Controllers\LicenseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:12,1'])->group(function (): void {
    Route::get('installation/licenses', [LicenseController::class, 'index'])->name('licenses.index');
    Route::post('installation/licenses/import', [LicenseController::class, 'store'])->name('licenses.import');
});
