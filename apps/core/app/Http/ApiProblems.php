<?php

namespace App\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiProblems
{
    /** Fixed instance protocol reasons; arbitrary exception messages remain private. */
    private const IDENTITY_GRANT_REJECTIONS = [
        'identity_grant_responsible_unavailable' => 403,
        'identity_grant_subject_conflict' => 409,
        'identity_grant_stale_revision' => 409,
        'identity_grant_revision_conflict' => 409,
        'identity_grant_missing' => 409,
        'identity_grant_role_conflict' => 409,
        'identity_grant_not_effective' => 409,
        'identity_grant_revoked' => 409,
        'active_group_limit_reached' => 409,
        'protocol_replay_conflict' => 409,
    ];

    public static function render(Throwable $error, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }
        $status = match (true) {
            $error instanceof ValidationException => 422,
            $error instanceof AuthenticationException => 401,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            default => 500,
        };
        [$code, $title] = match ($status) {
            401 => ['authentication_required', 'Geldige authenticatie is vereist.'],
            403 => ['operation_denied', 'Deze handeling is niet toegestaan.'],
            404 => ['resource_unavailable', 'Deze bron is niet beschikbaar.'],
            409 => ['operation_conflict', 'Deze handeling geeft een conflict.'],
            412 => ['version_conflict', 'De versie is gewijzigd.'],
            422 => ['validation_failed', 'Controleer de invoer.'],
            428 => ['precondition_required', 'Een versievoorwaarde is vereist.'],
            429 => ['rate_limited', 'Probeer later opnieuw.'],
            default => ['service_error', 'De handeling kan nu niet worden uitgevoerd.'],
        };
        if ($request->routeIs('instance.identity-management-grant') && $error instanceof HttpExceptionInterface
            && (self::IDENTITY_GRANT_REJECTIONS[$error->getMessage()] ?? null) === $status) {
            $code = $error->getMessage();
        }
        if ($request->routeIs('instance.identity-management-grant', 'instance.domain-management-grant') && $error instanceof HttpExceptionInterface && $status === 410 && $error->getMessage() === 'capability_retired') {
            $code = 'capability_retired';
            $title = 'Deze oude Control-toekenning is beëindigd.';
        }
        $context = $request->attributes->get('kampilo.context');
        if ($context instanceof ExecutionContext && $error instanceof HttpExceptionInterface && $status === 403 && $error->getMessage() === 'recent_mfa_required') {
            $code = 'recent_mfa_required';
            $title = 'Bevestig MFA opnieuw via je accountbeveiliging voordat je deze handeling uitvoert.';
        }

        return response()->json([
            'type' => 'urn:kampilo:problem:'.$code,
            'title' => $title, 'status' => $status, 'code' => $code,
            'request_id' => $context instanceof ExecutionContext ? $context->requestId : (string) Str::uuid(),
        ], $status, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }
}
