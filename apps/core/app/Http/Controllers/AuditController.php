<?php

namespace App\Http\Controllers;

use App\Security\AccessAudit;
use App\Security\CurrentAuthorization;
use App\Security\PrivilegedMfa;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Kampilo\Contracts\ExecutionContext;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** The GET shell carries no events. Only a scoped POST can release audit data. */
final class AuditController
{
    private const SIZE = 6;

    public function page(Request $request): Response
    {
        $this->reviewer($request);

        return Inertia::render('organisation-audit', ['organisation' => $request->attributes->get('kampilo.organisation')]);
    }

    private function reviewer(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless(AccessAudit::enabled() && $request->attributes->get('kampilo.audit_ready') === true
            && $context instanceof ExecutionContext && $context->credentialId === null
            && ! $request->headers->has('Authorization') && $request->hasSession(), 404);

        abort_unless(AccessAudit::canReview($context), 403);

        return $context;
    }

    public function __invoke(Request $request, PrivilegedMfa $mfa): JsonResponse
    {
        $context = $this->reviewer($request);
        try {
            $mfa->requireCurrent($context, $request);
            $proof = $request->session()->get(PrivilegedMfa::SESSION_KEY);
            abort_unless($proof['verified_at'] > now('UTC')->timestamp - 900, 403);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 403) {
                throw $error;
            }

            return response()->json(['code' => 'recent_mfa_required'], 403);
        }

        abort_unless($request->isMethod('POST') && $request->isJson() && $request->expectsJson()
            && $request->query->count() === 0, 422);
        $input = $request->json()->all();
        $rules = [
            'from' => ['date_format:Y-m-d'],
            'until' => ['date_format:Y-m-d'],
            'actor' => ['string', 'regex:/\A[a-f0-9]{32}\z/'],
            'channel' => ['string', 'in:api,web,job'],
            'kind' => ['string', 'in:mutation,read,output,request,review'],
            'operation' => ['string', 'regex:/\A[a-z][a-z0-9._-]{1,99}\z/'],
            'outcome' => ['string', 'in:committed,released,accepted,redirected,denied,unavailable,throttled,invalid,failed'],
            'event' => ['uuid'],
            'snapshot' => ['uuid'],
            'page' => ['integer', 'between:1,1000'],
        ];
        abort_if(array_diff_key($input, $rules) !== [] || Validator::make($input, $rules)->fails()
            || ($input['from'] ?? '') > ($input['until'] ?? '9999-12-31')
            || (isset($input['event']) && count($input) !== 1), 422);

        try {
            $events = DB::table('access_audit')->where('organisation_id', $context->organisationId);
            if (isset($input['event'])) {
                $event = $events->where('id', $input['event'])->first();
                abort_if($event === null, 404);
                $request->attributes->set('kampilo.audit_detail', $event->id);

                $view = $this->project($event, true);
                $view['member'] = $event->actor_id !== null
                    && app(CurrentAuthorization::class)->allows($context, 'core', 'core.users.view')
                    ? DB::table('memberships')->where('organisation_id', $context->organisationId)
                        ->where('user_id', $event->actor_id)->where('status', 'active')->value('public_id')
                    : null;

                return $this->reply(['event' => $view]);
            }

            return $this->listing($events, $input);
        } catch (HttpExceptionInterface $error) {
            throw $error;
        } catch (Throwable) {
            AccessAudit::unavailable();
            abort(503);
        }
    }

    /** @param array<string,mixed> $input */
    private function listing(Builder $events, array $input): JsonResponse
    {
        // Reading the log generates a new entry. Pin the upper bound when paging.
        if (isset($input['snapshot'])) {
            $cut = (clone $events)->where('id', $input['snapshot'])->first(['created_at', 'id']);
            abort_if($cut === null, 404);
            $events->where(static function (Builder $q) use ($cut): void {
                $q->where('created_at', '<', $cut->created_at)
                    ->orWhere(fn (Builder $same) => $same->where('created_at', $cut->created_at)->where('id', '<=', $cut->id));
            });
        }
        if (isset($input['from'])) {
            $events->where('created_at', '>=', $input['from'].' 00:00:00');
        }
        if (isset($input['until'])) {
            $events->where('created_at', '<=', $input['until'].' 23:59:59');
        }
        foreach (['actor', 'channel', 'kind', 'operation', 'outcome'] as $field) {
            if (isset($input[$field])) {
                $events->where($field === 'actor' ? 'actor_tag' : $field, $input[$field]);
            }
        }
        $page = (int) ($input['page'] ?? 1);
        $total = (clone $events)->count();
        $rows = $events->orderByDesc('created_at')->orderByDesc('id')->forPage($page, self::SIZE)->get();

        return $this->reply([
            'page' => $page, 'page_size' => self::SIZE, 'total' => $total,
            'snapshot' => $input['snapshot'] ?? $rows->first()?->id,
            'data' => $rows->map(fn (object $row) => $this->project($row, false))->values()->all(),
        ]);
    }

    /** No raw user, object, client, or request identifiers. No changes, queries or payloads. */
    private function project(object $row, bool $detail): array
    {
        $view = [
            'id' => $row->id, 'time_utc' => $row->created_at, 'actor' => $row->actor_tag,
            'channel' => $row->channel, 'operation' => $row->operation,
            'kind' => $row->kind, 'outcome' => $row->outcome, 'occurrences' => (int) $row->occurrences,
        ];
        if ($detail) {
            $view['client'] = $row->client_tag;
            $view['request'] = AccessAudit::tag($row->organisation_id, 'request', $row->request_id);
            if ($row->kind === 'mutation') {
                $view['version'] = DB::table('mutation_audit')->where('organisation_id', $row->organisation_id)
                    ->where('id', $row->id)->value('resource_version');
            }
        }

        return $view;
    }

    private function reply(array $payload): JsonResponse
    {
        return response()->json($payload, 200, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
