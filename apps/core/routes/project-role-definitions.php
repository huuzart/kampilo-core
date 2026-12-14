<?php

use App\Http\Controllers\ProjectRoleDefinitionsController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = ($transport === 'api' ? 'api/v1/' : '').'organisations/{organisation}/settings/project-roles/{app}';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->prefix($prefix)->whereUuid('organisation')
        ->name('core-project-roles.'.$transport.'.')->group(function (): void {
            Route::get('/', [ProjectRoleDefinitionsController::class, 'index'])->where('app', '[a-z][a-z0-9-]*')->name('index');
            Route::post('/', [ProjectRoleDefinitionsController::class, 'save'])->where('app', '[a-z][a-z0-9-]*')->middleware('kampilo.mfa')->name('create');
            Route::put('/{role}', [ProjectRoleDefinitionsController::class, 'save'])->where(['app' => '[a-z][a-z0-9-]*', 'role' => '[a-z0-9][a-z0-9_-]{0,99}'])
                ->middleware('kampilo.mfa')->name('update');
            Route::patch('/{role}/status', [ProjectRoleDefinitionsController::class, 'setArchived'])->where(['app' => '[a-z][a-z0-9-]*', 'role' => '[a-z0-9][a-z0-9_-]{0,99}'])
                ->middleware('kampilo.mfa')->name('archive');
            Route::delete('/{role}', [ProjectRoleDefinitionsController::class, 'deleteArchived'])->where(['app' => '[a-z][a-z0-9-]*', 'role' => '[a-z0-9][a-z0-9_-]{0,99}'])
                ->middleware('kampilo.mfa')->name('delete');
        });
}
