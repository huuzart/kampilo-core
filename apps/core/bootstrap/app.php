<?php

use App\Http\ApiProblems;
use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentityReady;
use App\Http\Middleware\OrganisationApiContext;
use App\Http\Middleware\OrganisationWebContext;
use App\Http\Middleware\PreSchemaBootstrap;
use App\Http\Middleware\PrivateResponses;
use App\Http\Middleware\RequirePrivilegedMfa;
use App\Http\Middleware\TenantHostContext;
use App\Identity\VerificationMailFailure;
use App\Installation\BootstrapFailure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([PreSchemaBootstrap::class, 'web', 'throttle:installation'])->group(__DIR__.'/../routes/installation.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CanonicalHost::class);
        $middleware->append(PrivateResponses::class);
        $middleware->append(\App\Http\Middleware\AuditResponses::class);
        $middleware->prependToPriorityList(StartSession::class, PreSchemaBootstrap::class);
        $middleware->group('kampilo.web', ['web', 'auth', 'identity.ready', OrganisationWebContext::class]);
        $middleware->group('kampilo.api', ['api', TenantHostContext::class, OrganisationApiContext::class, 'throttle:core-api']);
        $middleware->alias(['kampilo.mfa' => RequirePrivilegedMfa::class, 'identity.ready' => IdentityReady::class]);
        $middleware->redirectGuestsTo(fn (Request $request): string => is_string($request->attributes->get('kampilo.host_organisation_id')) ? 'https://'.$request->getHost().'/login' : route('login'));
        $middleware->authenticateSessions();
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'kampilo_choice']);
        // Rich-text text nodes are content: leading/trailing spaces are not form noise.
        $middleware->trimStrings(except: ['descriptionRichText.*']);

        $middleware->web(append: [
            TenantHostContext::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['bootstrap_secret', 'token', 'document', 'bundle', 'code', 'recovery_code']);
        $exceptions->dontReport([BootstrapFailure::class, VerificationMailFailure::class]);
        $exceptions->render(fn (Throwable $error, Request $request) => ApiProblems::render($error, $request));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
