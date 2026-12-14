<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kampilo\Contracts\ExecutionContext;
use LogicException;
use stdClass;
use Throwable;

final class NotificationRunner
{
    public function __construct(private RegisteredNotifications $registry, private NotificationService $notifications, private NotificationMailSender $mail) {}

    /** @return array{acquired: bool, events: int, deliveries: int} */
    public function run(int $batch = 20): array
    {
        if ($batch < 1 || $batch > 100) {
            throw new LogicException('NOTIFICATION_BATCH_INVALID');
        }
        $owner = (string) Str::uuid7();
        $started = microtime(true);
        $lease = DB::transaction(function () use ($owner): ?int {
            $row = DB::table('notification_runner_lease')->where('name', 'notifications')->lockForUpdate()->first();
            if ($row === null || ($row->expires_at !== null && now()->lessThan((string) $row->expires_at))) {
                return null;
            }
            $fence = (int) $row->fence + 1;
            DB::table('notification_runner_lease')->where('name', 'notifications')->update([
                'owner' => $owner, 'fence' => $fence, 'expires_at' => now()->addSeconds(45),
            ]);

            return $fence;
        });
        if ($lease === null) {
            return ['acquired' => false, 'events' => 0, 'deliveries' => 0];
        }
        $events = 0;
        $deliveries = 0;
        try {
            $this->fenced($owner, $lease, function () use ($owner): void {
                // A previous accepted-but-unconfirmed SMTP attempt is uncertain, never automatically replayed.
                DB::table('notification_deliveries')->where('status', 'processing')->where('lease_owner', '!=', $owner)
                    ->update(['status' => 'uncertain', 'error_code' => 'PREVIOUS_ATTEMPT_UNCONFIRMED', 'updated_at' => now()]);
            });
            foreach ($this->fairBatch('notification_outbox', 'event_cursor', $batch, $owner, $lease) as $event) {
                if (microtime(true) - $started > 20) {
                    break;
                }
                $this->fenced($owner, $lease, fn () => $this->materialize($event));
                $events++;
            }
            foreach ($this->fairBatch('notification_deliveries', 'delivery_cursor', $batch, $owner, $lease) as $delivery) {
                if (microtime(true) - $started > 20) {
                    break;
                }
                $this->deliver($delivery, $owner, $lease);
                $deliveries++;
            }
        } finally {
            DB::table('notification_runner_lease')->where('name', 'notifications')->where('owner', $owner)->where('fence', $lease)
                ->update(['owner' => null, 'expires_at' => null]);
        }

        return ['acquired' => true, 'events' => $events, 'deliveries' => $deliveries];
    }

    private function materialize(stdClass $event): void
    {
        $definition = $this->registry->definition((string) $event->type);
        $pending = DB::table('notification_recipients')->where('organisation_id', $event->organisation_id)->where('event_id', $event->id);
        // Finish each finite sweep before retrying recipients whose inbox stayed full.
        // Both waiting states are durable, so a new process resumes the same sweep.
        if (! (clone $pending)->whereIn('status', ['selected', 'capacity_pending'])->exists()) {
            (clone $pending)->where('status', 'capacity_deferred')->update(['status' => 'capacity_pending']);
        }
        $recipients = DB::table('notification_recipients')->where('organisation_id', $event->organisation_id)
            ->where('event_id', $event->id)->whereIn('status', ['selected', 'capacity_pending'])
            ->orderByRaw("CASE WHEN status = 'selected' THEN 0 ELSE 1 END")->orderBy('user_id')->limit(100)->get();
        foreach ($recipients as $recipient) {
            $context = new ExecutionContext((int) $recipient->user_id, (string) $event->organisation_id, (string) $event->request_id);
            $status = 'suppressed';
            if ($definition !== null && $this->notifications->canOpen($context, $event)) {
                if (! $this->makeInboxSpace($context, (string) $event->id)) {
                    DB::table('notification_recipients')->where('organisation_id', $event->organisation_id)->where('event_id', $event->id)
                        ->where('user_id', $recipient->user_id)->update(['status' => $recipient->status === 'selected' ? 'capacity_pending' : 'capacity_deferred']);

                    continue;
                }
                DB::table('notification_inbox')->insertOrIgnore([
                    'id' => (string) Str::uuid7(), 'organisation_id' => $event->organisation_id, 'event_id' => $event->id,
                    'user_id' => $recipient->user_id, 'created_at' => now(),
                ]);
                if ($this->notifications->emailEnabled($context, $definition->category)) {
                    DB::table('notification_deliveries')->insertOrIgnore([
                        'id' => (string) Str::uuid7(), 'organisation_id' => $event->organisation_id, 'event_id' => $event->id,
                        'user_id' => $recipient->user_id, 'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $status = 'materialized';
            }
            DB::table('notification_recipients')->where('organisation_id', $event->organisation_id)->where('event_id', $event->id)
                ->where('user_id', $recipient->user_id)->update(['status' => $status]);
        }
        $remaining = (clone $pending)->whereIn('status', ['selected', 'capacity_pending', 'capacity_deferred'])->exists();
        DB::table('notification_outbox')->where('organisation_id', $event->organisation_id)->where('id', $event->id)
            ->update(['status' => $remaining ? 'queued' : 'materialized', 'updated_at' => now()]);
    }

    private function makeInboxSpace(ExecutionContext $context, string $eventId): bool
    {
        $active = DB::table('notification_inbox')->where('organisation_id', $context->organisationId)
            ->where('user_id', $context->actorId)->whereNull('archived_at');
        if ((clone $active)->where('event_id', $eventId)->exists()) {
            return true;
        }
        if ((clone $active)->count() < 1000) {
            return true;
        }
        // Keep history; retire only already-read rows in this exact account/tenant.
        $readIds = (clone $active)->whereNotNull('read_at')->orderBy('id')->limit(100)->pluck('id');
        if ($readIds->isNotEmpty()) {
            DB::table('notification_inbox')->where('organisation_id', $context->organisationId)->where('user_id', $context->actorId)
                ->whereIn('id', $readIds)->whereNotNull('read_at')->whereNull('archived_at')->update(['archived_at' => now()]);
        }

        return (clone $active)->count() < 1000;
    }

    private function deliver(stdClass $delivery, string $owner, int $fence): void
    {
        $event = DB::table('notification_outbox')->where('organisation_id', $delivery->organisation_id)->where('id', $delivery->event_id)->first();
        $user = User::query()->find((int) $delivery->user_id);
        $definition = $event === null ? null : $this->registry->definition((string) $event->type);
        $context = new ExecutionContext((int) $delivery->user_id, (string) $delivery->organisation_id, (string) Str::uuid7());
        if ($event === null || $definition === null || $user === null || ! $this->notifications->canOpen($context, $event) || ! $this->notifications->emailEnabled($context, $definition->category)) {
            $this->fenced($owner, $fence, fn () => $this->deliveryQuery($delivery)->update(['status' => 'suppressed', 'updated_at' => now()]));

            return;
        }
        if (! $this->mail->available($user)) {
            $this->fenced($owner, $fence, fn () => $this->deliveryQuery($delivery)->update(['error_code' => 'SMTP_TEST_CONFIGURATION_REQUIRED', 'updated_at' => now()]));

            return;
        }
        $claimed = $this->fenced($owner, $fence, fn () => $this->deliveryQuery($delivery)->where('status', 'queued')->update([
            'status' => 'processing', 'lease_owner' => $owner, 'lease_fence' => $fence, 'error_code' => null, 'updated_at' => now(),
        ]));
        if ($claimed !== 1) {
            return;
        }
        $status = 'provideraccepted';
        $error = null;
        try {
            $this->mail->send($user, $definition->title, $definition->message);
        } catch (LogicException) {
            $status = 'failed';
            $error = 'TRANSPORT_PRECONDITION_FAILED';
        } catch (Throwable) {
            // SMTP may have accepted before the response failed. Preserve that uncertainty; never log the exception.
            $status = 'uncertain';
            $error = 'TRANSPORT_OUTCOME_UNCERTAIN';
        }
        $this->fenced($owner, $fence, fn () => $this->deliveryQuery($delivery)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_fence', $fence)
            ->update(['status' => $status, 'error_code' => $error, 'updated_at' => now()]));
    }

    private function deliveryQuery(stdClass $delivery): Builder
    {
        return DB::table('notification_deliveries')->where('organisation_id', $delivery->organisation_id)->where('id', $delivery->id);
    }

    /** @return list<stdClass> */
    private function fairBatch(string $table, string $cursorField, int $batch, string $owner, int $fence): array
    {
        return $this->fenced($owner, $fence, function () use ($table, $cursorField, $batch): array {
            $cursor = DB::table('notification_runner_lease')->where('name', 'notifications')->value($cursorField);
            $query = DB::table($table)->where('status', 'queued')->select('organisation_id')->distinct()->orderBy('organisation_id');
            $organisations = (clone $query)->when($cursor !== null, fn ($query) => $query->where('organisation_id', '>', $cursor))->limit($batch)->pluck('organisation_id')->all();
            if ($cursor !== null && count($organisations) < $batch) {
                $wrapped = (clone $query)->where('organisation_id', '<=', $cursor)->limit($batch - count($organisations))->pluck('organisation_id')->all();
                $organisations = array_merge($organisations, $wrapped);
            }
            $rows = [];
            foreach ($organisations as $organisation) {
                $row = DB::table($table)->where('status', 'queued')->where('organisation_id', $organisation)
                    ->when($table === 'notification_outbox', fn ($query) => $query->orderBy('updated_at'))->orderBy('id')->first();
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
            if ($rows !== []) {
                DB::table('notification_runner_lease')->where('name', 'notifications')->update([$cursorField => (string) $rows[count($rows) - 1]->organisation_id]);
            }

            return $rows;
        });
    }

    private function fenced(string $owner, int $fence, \Closure $operation): mixed
    {
        return DB::transaction(function () use ($owner, $fence, $operation): mixed {
            $lease = DB::table('notification_runner_lease')->where('name', 'notifications')->lockForUpdate()->first();
            if ($lease === null || $lease->owner !== $owner || (int) $lease->fence !== $fence || $lease->expires_at === null || now()->greaterThanOrEqualTo((string) $lease->expires_at)) {
                throw new LogicException('NOTIFICATION_LEASE_LOST');
            }

            return $operation();
        });
    }
}
