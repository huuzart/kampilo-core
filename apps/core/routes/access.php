<?php

use App\Http\Controllers\AccessManagementController;
use App\Http\Controllers\EmployeeActivationController;
use Illuminate\Support\Facades\Route;

foreach (['web', 'api'] as $transport) {
    $prefix = $transport === 'api' ? '/api/v1' : '';
    $routes = Route::middleware('kampilo.'.$transport);
    if ($transport === 'api') {
        $routes->withoutMiddleware('web');
    }
    $routes->group(function () use ($prefix, $transport): void {
        foreach (['employees', 'groups'] as $kind) {
            Route::get($prefix.'/organisations/{organisation}/'.$kind, [AccessManagementController::class, 'index'])->whereUuid('organisation')->defaults('kind', $kind)->name('access.'.$transport.'.'.$kind.'.index');
            Route::get($prefix.'/organisations/{organisation}/'.$kind.'/{resource}', [AccessManagementController::class, 'show'])->whereUuid(['organisation', 'resource'])->defaults('kind', $kind)->name('access.'.$transport.'.'.$kind.'.show');
        }
        foreach ([['post', 'employees', 'employees.create'], ['patch', 'employees/{resource}', 'employees.update'], ['post', 'employees/{resource}/status', 'employees.status'], ['put', 'employees/{resource}/groups', 'employees.groups'], ['post', 'employees/{resource}/invitations', 'employees.invite'], ['post', 'groups', 'groups.create'], ['patch', 'groups/{resource}', 'groups.update'], ['delete', 'groups/{resource}', 'groups.delete'], ['put', 'groups/{resource}/permissions', 'groups.permissions'], ['put', 'groups/{resource}/members', 'groups.members']] as [$method,$path,$operation]) {
            Route::$method($prefix.'/organisations/{organisation}/'.$path, [AccessManagementController::class, $method === 'delete' ? 'destroy' : 'write'])->whereUuid(['organisation', 'resource'])->defaults('operation', $operation)->middleware('kampilo.mfa')->name('access.'.$transport.'.'.$operation);
        }
    });
}

Route::middleware(['throttle:10,1', 'signed'])->group(function (): void {
    Route::get('/employee-activations/{activation}', [EmployeeActivationController::class, 'show'])->whereUuid('activation')->name('access.activation.show');
    Route::post('/employee-activations/{activation}', [EmployeeActivationController::class, 'store'])->whereUuid('activation')->name('access.activation.store');
});

Route::get('/api/v1/organisations/{organisation}/me/permissions', [AccessManagementController::class, 'ownPermissions'])->whereUuid('organisation')->middleware('kampilo.api')->withoutMiddleware('web')->name('access.api.me.permissions');
