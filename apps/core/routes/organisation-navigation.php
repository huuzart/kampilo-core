<?php

use App\Http\Controllers\OrganisationAppAccessController;
use App\Http\Controllers\OrganisationNavigationController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = $transport === 'api' ? '/api/v1' : '';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        Route::get($prefix.'/organisations/{organisation}/app-launcher', [OrganisationNavigationController::class, 'apps'])->whereUuid('organisation')->name('organisation-navigation.'.$transport.'.apps');
        Route::get($prefix.'/organisations/{organisation}/settings', [OrganisationNavigationController::class, 'settings'])->whereUuid('organisation')->name('organisation-navigation.'.$transport.'.settings');
        Route::get($prefix.'/organisations/{organisation}/settings/app-access', [OrganisationAppAccessController::class, 'index'])->whereUuid('organisation')->name('organisation-navigation.'.$transport.'.app-access');
        Route::put($prefix.'/organisations/{organisation}/settings/app-access', [OrganisationAppAccessController::class, 'update'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('organisation-navigation.'.$transport.'.update-app-access');
        Route::get($prefix.'/organisations/{organisation}/access-rights', [OrganisationNavigationController::class, 'rights'])->whereUuid('organisation')->name('organisation-navigation.'.$transport.'.rights');
    });
}

Route::get('/organisations/{organisation}/settings/person-relations', [OrganisationNavigationController::class, 'personalRelations'])
    ->middleware('kampilo.web')->whereUuid('organisation')->name('organisation-navigation.web.person-relations');
