<?php

namespace App\Notifications;

use App\Security\CurrentAuthorization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use stdClass;

final class NotificationService
{
    public function __construct(private RegisteredNotifications $registry, private Authorization $authorization) {}

    public function canOpen(ExecutionContext $context, stdClass $event): bool
    {
        if ($context->organisationId !== (string) $event->organisation_id || (int) $event->schema_version !== 1) {
            return false;
        }
        $definition = $this->registry->definition((string) $event->type);

        return $definition !== null
            && $this->authorization->allows($context, $definition->appId, $definition->permission)
            && ($definition->resourceVisible)($context, (string) $event->resource_id);
    }

    /** @return array{items: list<array<string, mixed>>, unreadCount: int, nextCursor: ?string, state: string, capacityState: string} */
    public function inbox(ExecutionContext $context, string $state = 'all', ?string $cursor = null): array
    {
        $operation = fn (): array => $this->readInbox($context, $state, $cursor);

        return $this->authorization instanceof CurrentAuthorization ? $this->authorization->readSnapshot($operation) : $operation();
    }

    /** @return array{items: list<array<string, mixed>>, unreadCount: int, nextCursor: ?string, state: string, capacityState: string} */
    private function readInbox(ExecutionContext $context, string $state, ?string $cursor): array
    {
        $this->authorization->require($context, 'core', 'core.notifications.read');
        abort_unless(in_array($state, ['all', 'unread', 'archived'], true) && ($cursor === null || Str::isUuid($cursor)), 422);
        $query = DB::table('notification_inbox as inbox')
            ->join('notification_outbox as event', function ($join): void {
                $join->on('event.organisation_id', '=', 'inbox.organisation_id')->on('event.id', '=', 'inbox.event_id');
            })
            ->where('inbox.organisation_id', $context->organisationId)->where('inbox.user_id', $context->actorId)
            ->when($state === 'archived', fn ($query) => $query->whereNotNull('inbox.archived_at')->when($cursor !== null, fn ($query) => $query->where('inbox.id', '>', $cursor)), fn ($query) => $query->whereNull('inbox.archived_at'))
            ->select(['event.*', 'inbox.id as inbox_id', 'inbox.read_at', 'inbox.created_at as inbox_created_at'])
            ->orderBy('inbox.id');
        // Only the bounded active inbox is scanned; archived read history is excluded.
        $active = $state === 'archived' ? $this->readInbox($context, 'unread', null) : null;
        $fetched = $query->limit($state === 'archived' ? 1001 : 1000)->get();
        $rows = $fetched->take(1000);
        $items = [];
        $unreadCount = $active['unreadCount'] ?? 0;
        $nextCursor = null;
        $visibility = [];
        foreach ($rows as $event) {
            $visibilityKey = json_encode([$event->type, $event->resource_id, $event->schema_version], JSON_THROW_ON_ERROR);
            $visibility[$visibilityKey] ??= $this->canOpen($context, $event);
            if (! $visibility[$visibilityKey]) {
                continue;
            }
            if ($state !== 'archived' && $event->read_at === null) {
                $unreadCount++;
            }
            if (($cursor !== null && strcmp((string) $event->inbox_id, $cursor) <= 0) || ($state === 'unread' && $event->read_at !== null)) {
                continue;
            }
            if (count($items) === 25) {
                $nextCursor = (string) $items[24]['id'];
                if ($state === 'archived') {
                    break;
                }

                continue;
            }
            $definition = $this->registry->definition((string) $event->type);
            assert($definition !== null);
            $delivery = DB::table('notification_deliveries')->where('organisation_id', $context->organisationId)
                ->where('event_id', $event->id)->where('user_id', $context->actorId)->first();
            $items[] = [
                'id' => (string) $event->inbox_id, 'eventId' => (string) $event->id, 'type' => $definition->type,
                'category' => $definition->category, 'title' => $definition->title, 'text' => $definition->message,
                'href' => '/organisations/'.$context->organisationId.'/notifications/'.$event->inbox_id.'/open',
                'readAt' => $event->read_at === null ? null : Carbon::parse((string) $event->read_at, 'UTC')->toIso8601String(), 'createdAt' => Carbon::parse((string) $event->inbox_created_at, 'UTC')->toIso8601String(),
                'emailStatus' => $delivery === null ? null : (string) $delivery->status,
            ];
        }

        if ($state === 'archived' && $nextCursor === null && $fetched->count() > 1000) {
            $nextCursor = (string) $rows->last()->inbox_id;
        }

        return ['items' => $items, 'unreadCount' => $unreadCount, 'nextCursor' => $nextCursor, 'state' => $state,
            'capacityState' => $active['capacityState'] ?? ($rows->count() === 1000 && $rows->every(fn ($row): bool => $row->read_at === null) ? 'waiting_for_read' : 'available')];
    }

    public function markRead(ExecutionContext $context, string $id, bool $read): void
    {
        $this->authorization->require($context, 'core', 'core.notifications.update');
        $this->item($context, $id);
        DB::table('notification_inbox')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('id', $id)->update(['read_at' => $read ? now() : null]);
    }

    public function open(ExecutionContext $context, string $id): string
    {
        $this->authorization->require($context, 'core', 'core.notifications.read');
        $event = $this->item($context, $id, true);
        $definition = $this->registry->definition((string) $event->type);
        assert($definition !== null);
        $url = ($definition->resourceUrl)($context, (string) $event->resource_id);
        abort_unless(preg_match('~\A/organisations/'.preg_quote($context->organisationId, '~').'/[a-z0-9/_-]+\z~', $url) === 1, 404);

        return $url;
    }

    /** @return list<array{id: string, label: string, emailEnabled: bool}> */
    public function preferences(ExecutionContext $context): array
    {
        $this->authorization->require($context, 'core', 'core.notifications.read');
        $categories = [];
        foreach ($this->registry->all() as $definition) {
            if (! $this->authorization->allows($context, $definition->appId, $definition->permission)) {
                continue;
            }
            $categories[$definition->category] = [
                'id' => $definition->category, 'label' => $definition->title,
                'emailEnabled' => $this->emailEnabled($context, $definition->category),
            ];
        }

        return array_values($categories);
    }

    public function setPreference(ExecutionContext $context, string $category, bool $emailEnabled): void
    {
        $this->authorization->require($context, 'core', 'core.notifications.update');
        abort_unless(in_array($category, array_column($this->preferences($context), 'id'), true), 422);
        DB::table('notification_preferences')->updateOrInsert([
            'organisation_id' => $context->organisationId, 'user_id' => $context->actorId, 'category' => $category,
        ], ['email_enabled' => $emailEnabled, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function emailEnabled(ExecutionContext $context, string $category): bool
    {
        return (bool) DB::table('notification_preferences')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('category', $category)->value('email_enabled');
    }

    private function item(ExecutionContext $context, string $id, bool $allowArchived = false): stdClass
    {
        $item = DB::table('notification_inbox')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->where('id', $id)->when(! $allowArchived, fn ($query) => $query->whereNull('archived_at'))->first();
        abort_unless($item !== null, 404);
        $event = DB::table('notification_outbox')->where('organisation_id', $context->organisationId)->where('id', $item->event_id)->first();
        abort_unless($event !== null && $this->canOpen($context, $event), 404);

        return $event;
    }
}
