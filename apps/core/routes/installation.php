<?php

use App\Http\Controllers\InstallationController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

RateLimiter::for('installation', fn (Request $request) => Limit::perMinute(5)->by('bootstrap|'.$request->ip()));

// Registered outside the normal web.php group; PreSchemaBootstrap precedes web sessions.
Route::get('install', [InstallationController::class, 'show'])->name('installation.show');
Route::post('install', [InstallationController::class, 'store'])->name('installation.store');
