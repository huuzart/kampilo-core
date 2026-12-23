<?php

use App\Http\Controllers\DemoRequestController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\PrivacyController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DemoRequestController::class, 'index'])->name('home');
Route::middleware('kampilo.web')->get('/organisations/{organisation}/audit', [\App\Http\Controllers\AuditController::class, 'page'])
    ->whereUuid('organisation')->name('audit.web.page');
Route::middleware('kampilo.web')->post('/organisations/{organisation}/audit', \App\Http\Controllers\AuditController::class)
    ->whereUuid('organisation')->name('audit.web.index');
Route::get('/privacy', [PrivacyController::class, 'privacy'])->name('privacy');
Route::get('/cookies', [PrivacyController::class, 'cookies'])->name('cookies');
Route::redirect('/gdpr', '/privacy');
Route::redirect('/privacybeleid', '/privacy');
Route::redirect('/cookiebeleid', '/cookies');
Route::post('/demo-requests', [DemoRequestController::class, 'store'])->middleware('throttle:5,1')->name('demo-requests.store');
Route::post('/api/v1/demo-requests', [DemoRequestController::class, 'store'])->middleware('throttle:5,1')->name('demo-requests.api.store');

Route::middleware(['auth', 'identity.ready'])->group(function (): void {
    Route::get('dashboard', [OrganisationController::class, 'index'])->name('dashboard');
    Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::get('organisations/{organisation}', [OrganisationController::class, 'show'])
        ->whereUuid('organisation')
        ->name('organisations.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/organisation-onboarding.php';
require __DIR__.'/invitations.php';

require __DIR__.'/apps.php';
require __DIR__.'/notifications.php';

require __DIR__.'/licenses.php';

require __DIR__.'/control-onboarding.php';

require __DIR__.'/domains.php';

require __DIR__.'/access.php';

require __DIR__.'/organisation-navigation.php';

require __DIR__.'/permission-catalogue.php';
require __DIR__.'/project-role-definitions.php';

require __DIR__.'/contacts.php';
require __DIR__.'/contact-catalog.php';
require __DIR__.'/contact-extensions.php';
