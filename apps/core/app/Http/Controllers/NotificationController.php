<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\WorkspaceNotices;
use Symfony\Component\HttpFoundation\Response;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $notifications): Response
    {
        $context = $this->context($request);
        $input = $request->validate(['state' => 'sometimes|in:all,unread,archived', 'cursor' => 'sometimes|uuid', 'includeCapacity' => 'sometimes|boolean']);
        $props = ['organisation' => $request->attributes->get('kampilo.organisation')] + $notifications->inbox($context, (string) ($input['state'] ?? 'all'), isset($input['cursor']) ? (string) $input['cursor'] : null);

        // Existing v1 clients use a closed response shape; capacity is an explicit extension.
        if ($request->is('api/v1/*') && ! $request->boolean('includeCapacity')) {
            unset($props['capacityState']);
        }
        if (! $request->is('api/*') && (! $request->expectsJson() || $request->header('X-Inertia'))) {
            $props['notices'] = app(WorkspaceNotices::class)->current($context);
        }

        return $this->respond($request, 'inbox', $props);
    }

    public function read(Request $request, string $organisation, string $notification, NotificationService $notifications): Response
    {
        abort_unless(array_diff(array_keys($request->all()), ['read']) === [], 422);
        $input = $request->validate(['read' => 'required|boolean:strict']);
        $notifications->markRead($this->context($request), $notification, (bool) $input['read']);

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->noContent() : redirect('/organisations/'.$organisation.'/notifications', 303);
    }

    public function open(Request $request, string $organisation, string $notification, NotificationService $notifications): Response
    {
        $url = $notifications->open($this->context($request), $notification);

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['href' => $url]) : redirect($url);
    }

    public function preferences(Request $request, NotificationService $notifications): Response
    {
        return $this->respond($request, 'notification-preferences', ['organisation' => $request->attributes->get('kampilo.organisation'), 'categories' => $notifications->preferences($this->context($request))]);
    }

    public function updatePreferences(Request $request, string $organisation, NotificationService $notifications): Response
    {
        abort_unless(array_diff(array_keys($request->all()), ['category', 'emailEnabled']) === [], 422);
        $input = $request->validate(['category' => 'required|string|max:80', 'emailEnabled' => 'required|boolean:strict']);
        $notifications->setPreference($this->context($request), (string) $input['category'], (bool) $input['emailEnabled']);

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->noContent() : redirect('/organisations/'.$organisation.'/notification-preferences', 303);
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get('kampilo.context');
        abort_unless($context instanceof ExecutionContext, 403);

        return $context;
    }

    /** @param array<string, mixed> $props */
    private function respond(Request $request, string $component, array $props): Response
    {
        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json($props) : Inertia::render($component, $props)->toResponse($request);
    }
}
