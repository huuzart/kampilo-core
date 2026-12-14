<?php

namespace App\Http\Middleware;

use App\Installation\BootstrapFiles;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final class PreSchemaBootstrap
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $files = app(BootstrapFiles::class);
        $sessionConfiguration = config('session');
        $cacheConfiguration = config('cache');
        $originalLimiter = app(RateLimiter::class);
        $sessionManager = app(SessionManager::class);
        try {
            config([
                'session.driver' => 'file',
                'session.cookie' => 'kampilo_core_bootstrap_session',
                'session.files' => $files->privateDirectory('sessions'),
                'session.encrypt' => true,
                'session.http_only' => true,
                'session.domain' => null,
                'cache.default' => 'installation',
                'cache.stores.installation' => [
                    'driver' => 'file',
                    'path' => $files->privateDirectory('cache'),
                    'lock_path' => $files->privateDirectory('cache'),
                ],
            ]);
            $limiter = new RateLimiter(Cache::store('installation'));
            $callback = $originalLimiter->limiter('installation');
            if ($callback !== null) {
                $limiter->for('installation', $callback);
            }
            // Fortify resolves its limiter during provider boot. Configuration alone is insufficient.
            app()->instance(RateLimiter::class, $limiter);
            $sessionManager->forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('redirect');
            app()->forgetInstance(ResponseFactory::class);
            Auth::forgetGuards();

            return $next($request);
        } finally {
            config(['session' => $sessionConfiguration, 'cache' => $cacheConfiguration]);
            app()->instance(RateLimiter::class, $originalLimiter);
            $sessionManager->forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('redirect');
            app()->forgetInstance(ResponseFactory::class);
            Auth::forgetGuards();
        }
    }
}
