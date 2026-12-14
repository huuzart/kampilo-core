<?php

use App\Http\Controllers\PermissionCatalogueController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = $transport === 'api' ? '/api/v1' : '';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        Route::get($prefix.'/organisations/{organisation}/permissions', [PermissionCatalogueController::class, 'index'])->whereUuid('organisation')->name('access.'.$transport.'.permissions.index');
    });
}
