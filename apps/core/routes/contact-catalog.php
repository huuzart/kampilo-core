<?php

use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = $transport === 'api' ? '/api/v1' : '';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        $base = $prefix.'/organisations/{organisation}/contact-catalog';
        Route::get($base, [CatalogController::class, 'index'])->whereUuid('organisation')->name('catalog.'.$transport.'.index');
        Route::get($base.'/lookup', [CatalogController::class, 'lookup'])->whereUuid('organisation')->name('catalog.'.$transport.'.lookup');
        Route::get($base.'/{resource}', [CatalogController::class, 'show'])->whereUuid(['organisation', 'resource'])->name('catalog.'.$transport.'.show');
        Route::post($base.'/name-only', [CatalogController::class, 'write'])->whereUuid('organisation')
            ->defaults('operation', 'create')->middleware('kampilo.mfa')->name('catalog.'.$transport.'.create-name-only');
        Route::patch($base.'/{resource}/name-only', [CatalogController::class, 'write'])->whereUuid(['organisation', 'resource'])
            ->defaults('operation', 'update')->middleware('kampilo.mfa')->name('catalog.'.$transport.'.update-name-only');
        foreach ([
            ['post', '', 'create'], ['patch', '/{resource}', 'update'], ['post', '/{resource}/related-contacts', 'related-create'],
            ['post', '/{resource}/addresses', 'address-create'], ['patch', '/{resource}/addresses/{child}', 'address-update'],
            ['delete', '/{resource}/addresses/{child}', 'address-delete'], ['post', '/{resource}/addresses/{child}/primary', 'address-primary'],
            ['post', '/{resource}/relations', 'relation-create'], ['patch', '/{resource}/relations/{child}', 'relation-update'],
            ['post', '/{resource}/parent', 'branch-parent'],
            ['post', '/{resource}/relations/{child}/end', 'relation-end'], ['post', '/{resource}/archive', 'archive'], ['post', '/{resource}/restore', 'restore'],
        ] as [$method, $suffix, $operation]) {
            $action = $operation === 'address-delete' ? 'destroyAddress' : 'write';
            Route::$method($base.$suffix, [CatalogController::class, $action])->whereUuid(['organisation', 'resource', 'child'])->defaults('operation', $operation)->middleware('kampilo.mfa')->name('catalog.'.$transport.'.'.$operation);
        }
    });
}
