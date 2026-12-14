<?php

use App\Http\Controllers\ControlProtocolController;
use App\Http\Controllers\TenantLicenseController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api', 'throttle:30,1'])->withoutMiddleware('web')->group(function (): void {
    Route::post('/api/v1/instance/command-receipt', [ControlProtocolController::class, 'receipt'])->name('instance.command-receipt');
    Route::post('/api/v1/instance/welcome-status', [ControlProtocolController::class, 'welcomeStatus'])->name('instance.welcome-status');
    Route::post('/api/v1/instance/identity-management-grant', [ControlProtocolController::class, 'identityGrant'])->name('instance.identity-management-grant');
    Route::post('/api/v1/instance/domain-management-grant', [ControlProtocolController::class, 'domainGrant'])->name('instance.domain-management-grant');
    Route::post('/api/v1/instance/domain-report', [ControlProtocolController::class, 'domainReport'])->name('instance.domain-report');
    Route::post('/api/v1/instance/provisioning', [ControlProtocolController::class, 'provision'])->name('instance.provisioning');
    Route::post('/api/v1/instance/welcome-resend', [ControlProtocolController::class, 'resend'])->name('instance.welcome-resend');
    Route::post('/api/v1/instance/licenses', [ControlProtocolController::class, 'license'])->name('instance.licenses');
});
Route::middleware('throttle:10,1')->group(function (): void {
    Route::get('/welcome/{activation}', [WelcomeController::class, 'show'])->whereUuid('activation')->name('welcome.show');
    Route::post('/welcome/{activation}', [WelcomeController::class, 'store'])->whereUuid('activation')->name('welcome.store');
});
Route::middleware(['auth', 'identity.ready', 'throttle:12,1'])->group(function (): void {
    Route::get('/organisations/{organisation}/onboarding', [TenantLicenseController::class, 'show'])->whereUuid('organisation')->name('tenant.onboarding');
    Route::post('/organisations/{organisation}/license', [TenantLicenseController::class, 'store'])->whereUuid('organisation')->name('tenant.license.store');
});
