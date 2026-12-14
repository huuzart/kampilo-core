<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContactActivationController;
use App\Http\Controllers\ContactsController;
use App\Http\Controllers\OwnContactProfileController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = $transport === 'api' ? '/api/v1' : '';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        Route::get($prefix.'/organisations/{organisation}/contact-profile', [OwnContactProfileController::class, 'show'])->whereUuid('organisation')->name('contacts.'.$transport.'.own-profile.show');
        $profileWrite = Route::patch($prefix.'/organisations/{organisation}/contact-profile', [OwnContactProfileController::class, 'update'])->whereUuid('organisation')->name('contacts.'.$transport.'.own-profile.update');
        if ($transport === 'web') {
            $profileWrite->middleware(RequirePassword::using(null, 900));
        } else {
            $profileWrite->middleware('kampilo.mfa');
        }
        $base = $prefix.'/organisations/{organisation}/contacts';
        $readController = $transport === 'web' ? CatalogController::class : ContactsController::class;
        Route::get($base, [$readController, 'index'])->whereUuid('organisation')->name('contacts.'.$transport.'.index');
        Route::get($base.'/{resource}', [$readController, 'show'])->whereUuid(['organisation', 'resource'])->name('contacts.'.$transport.'.show');
        foreach ([['post', '', 'create'], ['patch', '/{resource}', 'update'], ['post', '/{resource}/groups', 'groups'], ['post', '/{resource}/invitations', 'invitations'], ['post', '/{resource}/app-access', 'app-access'], ['post', '/{resource}/account-status', 'account-status'], ['post', '/{resource}/super-admin', 'super-admin']] as [$method, $suffix, $operation]) {
            Route::$method($base.$suffix, [ContactsController::class, 'write'])->whereUuid(['organisation', 'resource'])->defaults('operation', $operation)->middleware('kampilo.mfa')->name('contacts.'.$transport.'.'.$operation);
        }
    });
}

Route::middleware(['throttle:10,1', 'signed'])->group(function (): void {
    Route::get('/contact-invitations/{invitation}', [ContactActivationController::class, 'show'])->whereUuid('invitation')->name('contacts.activation.show');
    Route::post('/contact-invitations/{invitation}', [ContactActivationController::class, 'store'])->whereUuid('invitation')->name('contacts.activation.store');
});
