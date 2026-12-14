<?php

use App\Http\Controllers\AppsController;
use Illuminate\Support\Facades\Route;

Route::middleware('kampilo.web')->group(function (): void {
    Route::get('/organisations/{organisation}/apps/{appId}/management-grant', [AppsController::class, 'managementPreview'])->whereUuid('organisation')->name('apps.management.preview');
    Route::post('/organisations/{organisation}/apps/{appId}/management-grant', [AppsController::class, 'grantManagement'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('apps.management.grant');
    Route::get('/organisations/{organisation}/apps', [AppsController::class, 'index'])->whereUuid('organisation')->name('apps.index');
    Route::post('/organisations/{organisation}/apps/{appId}', [AppsController::class, 'update'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('apps.update');
});
Route::middleware('kampilo.api')->withoutMiddleware('web')->group(function (): void {
    Route::get('/api/v1/organisations/{organisation}/apps/{appId}/management-grant', [AppsController::class, 'managementPreview'])->whereUuid('organisation')->name('api.apps.management.preview');
    Route::post('/api/v1/organisations/{organisation}/apps/{appId}/management-grant', [AppsController::class, 'grantManagement'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('api.apps.management.grant');
    Route::get('/api/v1/organisations/{organisation}/apps', [AppsController::class, 'index'])->whereUuid('organisation')->name('api.apps.index');
    Route::post('/api/v1/organisations/{organisation}/apps/{appId}', [AppsController::class, 'update'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('api.apps.update');
});
