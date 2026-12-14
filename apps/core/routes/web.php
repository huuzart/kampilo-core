<?php

use App\Http\Controllers\OrganisationController;
use Illuminate\Support\Facades\Route;


Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'identity.ready'])->group(function (): void {
    Route::get('dashboard', [OrganisationController::class, 'index'])->name('dashboard');
    Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::get('organisations/{organisation}', [OrganisationController::class, 'show'])
        ->whereUuid('organisation')
        ->name('organisations.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/invitations.php';

require __DIR__.'/apps.php';
require __DIR__.'/notifications.php';




require __DIR__.'/access.php';

require __DIR__.'/organisation-navigation.php';

require __DIR__.'/permission-catalogue.php';
require __DIR__.'/project-role-definitions.php';

require __DIR__.'/contacts.php';
require __DIR__.'/contact-catalog.php';
require __DIR__.'/contact-extensions.php';
