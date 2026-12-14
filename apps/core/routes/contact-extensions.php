<?php

use App\Http\Controllers\ContactExtensionsController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($transport): void {
        $base = ($transport === 'api' ? '/api/v1' : '').'/organisations/{organisation}/'.($transport === 'api' ? 'contact-catalog' : 'contacts');
        Route::get($base.'/{resource}/extensions/{extension}', [ContactExtensionsController::class, 'show'])
            ->whereUuid(['organisation', 'resource'])->where('extension', '[a-z][a-z0-9.-]{1,149}')
            ->name('contact-extensions.'.$transport.'.show');
    });
}
