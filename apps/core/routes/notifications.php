<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

foreach (['web' => '/organisations/{organisation}', 'api' => '/api/v1/organisations/{organisation}'] as $transport => $prefix) {
    $group = Route::middleware('kampilo.'.$transport)->prefix($prefix)->whereUuid('organisation');
    if ($transport === 'api') {
        $group->withoutMiddleware('web');
    }
    $group->group(function () use ($transport): void {
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.'.$transport.'.index');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.'.$transport.'.read');
        Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.'.$transport.'.open');
        Route::get('notification-preferences', [NotificationController::class, 'preferences'])->name('notifications.'.$transport.'.preferences');
        Route::patch('notification-preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.'.$transport.'.preferences.update');
    });
}
