<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $appearance = in_array($request->cookie('kampilo_choice'), ['v1.preferences', 'v1.d', 'v1.dn', 'v1.di'], true) ? $request->cookie('appearance') : null;
        View::share('appearance', in_array($appearance, ['light', 'dark'], true) ? $appearance : 'system');

        return $next($request);
    }
}
