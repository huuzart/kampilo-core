<?php

use App\Http\Controllers\DomainsController;
use Illuminate\Support\Facades\Route;

foreach (['web' => '/organisations/{organisation}/domains', 'api' => '/api/v1/organisations/{organisation}/domains'] as $transport => $prefix) {
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        Route::get($prefix, [DomainsController::class, 'index'])->whereUuid('organisation')->name(($transport === 'api' ? 'api.' : '').'domains.index');
        Route::post($prefix, [DomainsController::class, 'store'])->whereUuid('organisation')->middleware('kampilo.mfa')->name(($transport === 'api' ? 'api.' : '').'domains.store');
        Route::delete($prefix.'/{domain}', [DomainsController::class, 'destroy'])->whereUuid(['organisation', 'domain'])->middleware('kampilo.mfa')->name(($transport === 'api' ? 'api.' : '').'domains.destroy');
        Route::post($prefix.'/{domain}/verification-requests', [DomainsController::class, 'verify'])->whereUuid(['organisation', 'domain'])->middleware('kampilo.mfa')->name(($transport === 'api' ? 'api.' : '').'domains.verify');
    });
}
