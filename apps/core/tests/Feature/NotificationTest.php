<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\OrganisationRole;
use App\Models\User;
use App\Notifications\AuditedMutations;
use App\Notifications\BoundedMailSender;
use App\Notifications\NotificationMailSender;
use App\Notifications\NotificationRunner;
use App\Notifications\NotificationService;
use App\Notifications\RegisteredNotifications;
use App\Security\CentralPermissionRegistry;
use App\Tenancy\OrganisationAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\NotificationDefinition;
use Kampilo\Contracts\PermissionDefinition;
use LogicException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private RegisteredNotifications $registry;

    private NotificationService $notifications;

    private AuditedMutations $recorder;

    private Organisation $organisation;

    private User $actor;

    private Membership $membership;

    private string $resource;

    private ExecutionContext $context;

    protected function setUp(): void
    {
        parent::setUp();
        // The Core-only notification fixture explicitly declares its synthetic business permission.
        // Unknown stored role keys remain denied in the runtime; no business provider is required here.
        $permissions = app(CentralPermissionRegistry::class);
        $permissions->register('kampilo.hello', [new PermissionDefinition(
            '6fdb6f9c-e733-4ba0-a20b-580721fb922a', 'kampilo.hello', 'hello.records.read',
            'Synthetic notifications', 'Read synthetic notification resource', 'Isolated notification fixture only.',
        )]);
        $permissions->synchronize();
        $this->organisation = Organisation::query()->create(['name' => 'Synthetic notification A']);
        $this->actor = User::factory()->create();
        $this->membership = $this->join($this->actor, $this->organisation);
        $this->resource = (string) Str::uuid7();
        $this->context = new ExecutionContext($this->actor->id, $this->organisation->id, (string) Str::uuid7());
        $access = app(OrganisationAccess::class);
        $authorization = Mockery::mock(Authorization::class);
        $allows = static function (ExecutionContext $context, string $app, string $permission) use ($access): bool {
            $actor = User::query()->find($context->actorId);
            try {
                return $actor !== null && $access->resolve($actor, $context->organisationId)->allows($permission);
            } catch (HttpException) {
                return false;
            }
        };
        $authorization->shouldReceive('allows')->andReturnUsing($allows);
        $authorization->shouldReceive('require')->andReturnUsing(static function (ExecutionContext $context, string $app, string $permission) use ($allows): void {
            abort_unless($allows($context, $app, $permission), 403);
        });
        $authorization->shouldReceive('recipients')->andReturnUsing(static function (string $organisation, string $app, string $permission) use ($allows): array {
            return Membership::query()->where('organisation_id', $organisation)->where('status', 'active')->pluck('user_id')
                ->filter(static fn (int $actor): bool => $allows(new ExecutionContext($actor, $organisation, (string) Str::uuid7()), $app, $permission))->all();
        });
        $this->registry = new RegisteredNotifications;
        $this->registry->register(new NotificationDefinition(
            'hello.record.created', 'kampilo.hello', 'hello', 'Hello Kampilo', 'Er is een Hello-record aangemaakt.', 'hello.records.read',
            fn (ExecutionContext $context, string $resource): bool => $context->organisationId === $this->organisation->id && $resource === $this->resource,
            static fn (ExecutionContext $context, string $resource): string => '/organisations/'.$context->organisationId.'/hello/'.$resource,
        ));
        $this->notifications = new NotificationService($this->registry, $authorization);
        $this->recorder = new AuditedMutations($this->registry, $authorization);
    }

    public function test_mutation_audit_and_durable_event_survive_commit_and_contain_only_minimal_metadata(): void
    {
        $this->record();
        $this->assertDatabaseCount('mutation_audit', 1);
        $this->assertDatabaseCount('notification_outbox', 1);
        $this->assertDatabaseCount('notification_inbox', 0);
        $event = DB::table('notification_outbox')->first();
        $this->assertSame($this->resource, $event->resource_id);
        $this->assertSame('queued', $event->status);
        $this->assertObjectNotHasProperty('title', $event);
        $this->assertObjectNotHasProperty('internal_note', $event);
        $this->assertObjectNotHasProperty('payload', $event);
        $this->assertSame(['title', 'status'], json_decode(DB::table('mutation_audit')->value('changed_fields'), true));
        // Simulate a fresh process after business commit: a new runner recovers the durable event.
        $this->runner()->run();
        $this->assertDatabaseCount('notification_inbox', 1);
    }

    public function test_business_rollback_removes_audit_event_and_recipient_snapshot(): void
    {
        try {
            DB::transaction(function (): void {
                $this->recorder->record($this->context, 'hello.records.create', $this->resource, 1, ['title'], 'hello.record.created');
                throw new RuntimeException('Synthetic rollback');
            });
        } catch (RuntimeException) {
        }
        $this->assertDatabaseCount('mutation_audit', 0);
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->assertDatabaseCount('notification_recipients', 0);
    }

    public function test_recorder_requires_business_transaction_and_registered_event_type(): void
    {
        // RefreshDatabase owns a wrapping transaction. A separate connection to this same disposable
        // fixture uses the actual configured CI engine and has no transaction. No schema/data is changed.
        $originalConnection = DB::getDefaultConnection();
        config(['database.connections.notification_transaction_probe' => config('database.connections.'.$originalConnection)]);
        DB::setDefaultConnection('notification_transaction_probe');
        try {
            $this->recorder->record($this->context, 'hello.records.create', $this->resource, 1, ['title']);
            $this->fail('Recorder accepted no transaction.');
        } catch (LogicException $exception) {
            $this->assertSame('MUTATION_REQUIRES_TRANSACTION', $exception->getMessage());
        } finally {
            DB::purge('notification_transaction_probe');
            DB::setDefaultConnection($originalConnection);
        }
        try {
            DB::transaction(fn () => $this->recorder->record($this->context, 'hello.records.create', $this->resource, 1, ['title'], 'unknown.event'));
            $this->fail('Recorder accepted an unregistered event.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('NOTIFICATION_TYPE_UNREGISTERED', $exception->getMessage());
        }
        $this->assertDatabaseCount('mutation_audit', 0);
    }

    public function test_materialization_retry_creates_one_item_and_recipient_snapshot_never_expands(): void
    {
        $this->record();
        $lateUser = User::factory()->create();
        $this->join($lateUser, $this->organisation);
        $runner = $this->runner();
        $runner->run();
        DB::table('notification_outbox')->update(['status' => 'queued']);
        DB::table('notification_recipients')->update(['status' => 'selected']);
        $runner->run();
        $this->assertDatabaseCount('notification_inbox', 1);
        $this->assertDatabaseCount('notification_recipients', 1);
        $this->assertDatabaseMissing('notification_inbox', ['user_id' => $lateUser->id]);
    }

    public function test_revocation_while_event_waits_suppresses_inbox_and_external_delivery(): void
    {
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $this->membership->update(['status' => 'revoked']);
        $sender = $this->sender();
        $this->runner($sender)->run();
        $this->assertDatabaseCount('notification_inbox', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertSame(0, $sender->sent);
        $this->assertDatabaseHas('notification_recipients', ['status' => 'suppressed']);
    }

    public function test_tenant_inbox_count_and_fields_hide_other_recipients_and_revoked_resources(): void
    {
        $this->record();
        $this->runner()->run();
        $result = $this->notifications->inbox($this->context);
        $this->assertSame(1, $result['unreadCount']);
        $this->assertSame('Er is een Hello-record aangemaakt.', $result['items'][0]['text']);
        $id = $result['items'][0]['id'];
        $this->notifications->markRead($this->context, $id, true);
        $this->assertSame(0, $this->notifications->inbox($this->context)['unreadCount']);
        $this->notifications->markRead($this->context, $id, false);
        $this->assertSame(1, $this->notifications->inbox($this->context)['unreadCount']);
        $this->assertSame('/organisations/'.$this->organisation->id.'/hello/'.$this->resource, $this->notifications->open($this->context, $id));
        $other = User::factory()->create();
        $this->join($other, $this->organisation);
        $otherContext = new ExecutionContext($other->id, $this->organisation->id, (string) Str::uuid7());
        $this->assertSame(0, $this->notifications->inbox($otherContext)['unreadCount']);
        $this->assertSame([], $this->notifications->inbox($otherContext)['items']);
        try {
            $this->notifications->open($otherContext, $id);
            $this->fail('Other user opened a recipient item.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        DB::table('role_permissions')->where('permission', 'hello.records.read')->delete();
        $this->assertSame([], $this->notifications->inbox($this->context)['items']);
        $this->assertSame(0, $this->notifications->inbox($this->context)['unreadCount']);
        $this->expectException(HttpException::class);
        $this->notifications->open($this->context, $id);
    }

    public function test_foreign_tenant_cannot_read_mark_or_open_an_item(): void
    {
        $this->record();
        $this->runner()->run();
        $id = (string) DB::table('notification_inbox')->value('id');
        $b = Organisation::query()->create(['name' => 'Synthetic notification B']);
        $this->join($this->actor, $b);
        $bContext = new ExecutionContext($this->actor->id, $b->id, (string) Str::uuid7());
        $this->assertSame([], $this->notifications->inbox($bContext)['items']);
        foreach (['open', 'mark'] as $operation) {
            try {
                $operation === 'open' ? $this->notifications->open($bContext, $id) : $this->notifications->markRead($bContext, $id, true);
                $this->fail('Foreign tenant item became accessible.');
            } catch (HttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
        }
    }

    public function test_default_email_preference_creates_no_email_and_enabled_preference_renders_fake_transport(): void
    {
        $this->assertFalse($this->notifications->preferences($this->context)[0]['emailEnabled']);
        $this->record();
        $sender = $this->sender();
        $this->runner($sender)->run();
        $this->assertSame(0, $sender->sent);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $this->runner($sender)->run();
        $this->assertSame(1, $sender->sent);
        $this->assertSame('Hello Kampilo', $sender->title);
        $this->assertSame('Er is een Hello-record aangemaakt.', $sender->message);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'provideraccepted']);
    }

    public function test_mail_error_does_not_rollback_business_commit_and_uncertain_attempt_is_not_retried(): void
    {
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $sender = $this->sender(fail: true);
        $this->runner($sender)->run();
        $this->runner($sender)->run();
        $this->assertDatabaseCount('mutation_audit', 1);
        $this->assertDatabaseCount('notification_inbox', 1);
        $this->assertSame(1, $sender->sent);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'uncertain', 'error_code' => 'TRANSPORT_OUTCOME_UNCERTAIN']);
    }

    public function test_live_transport_is_blocked_without_explicit_recipient_and_hard_timeout(): void
    {
        Mail::fake();
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $sender = new BoundedMailSender;
        $this->assertFalse($sender->available($this->actor));
        $this->runner($sender)->run();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'queued', 'error_code' => 'SMTP_TEST_CONFIGURATION_REQUIRED']);
        Mail::assertNothingSent();
        config(['notifications.live_email_enabled' => true, 'mail.default' => 'smtp', 'notifications.allowed_recipient' => $this->actor->email, 'mail.mailers.smtp.timeout' => null]);
        $this->assertFalse($sender->available($this->actor));
        config(['mail.mailers.smtp.timeout' => 5]);
        $this->assertTrue($sender->available($this->actor));
        $this->assertFalse($sender->available(User::factory()->create()));
    }

    public function test_revocation_before_waiting_email_delivery_suppresses_external_send(): void
    {
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $this->runner(new BoundedMailSender)->run();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'queued']);
        $this->membership->update(['status' => 'revoked']);
        $sender = $this->sender();
        $this->runner($sender)->run();
        $this->assertSame(0, $sender->sent);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'suppressed']);
    }

    public function test_overlap_refuses_active_lease_and_interrupted_processing_becomes_uncertain(): void
    {
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        DB::table('notification_runner_lease')->update(['owner' => (string) Str::uuid7(), 'expires_at' => now()->addMinute()]);
        $this->assertFalse($this->runner()->run()['acquired']);
        $this->assertDatabaseCount('notification_inbox', 0);
        DB::table('notification_runner_lease')->update(['expires_at' => now()->subSecond()]);
        $this->runner(new BoundedMailSender)->run();
        DB::table('notification_deliveries')->update(['status' => 'processing', 'lease_owner' => (string) Str::uuid7()]);
        $sender = $this->sender();
        $this->runner($sender)->run();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'uncertain', 'error_code' => 'PREVIOUS_ATTEMPT_UNCONFIRMED']);
        $this->assertSame(0, $sender->sent);
    }

    public function test_lease_loss_cannot_finalize_or_release_new_owner_state(): void
    {
        $this->notifications->setPreference($this->context, 'hello', true);
        $this->record();
        $newOwner = (string) Str::uuid7();
        $sender = $this->sender(afterSend: static function () use ($newOwner): void {
            DB::table('notification_runner_lease')->update(['owner' => $newOwner, 'fence' => 100, 'expires_at' => now()->addMinute()]);
        });
        try {
            $this->runner($sender)->run();
            $this->fail('Lost lease finalized external outcome.');
        } catch (LogicException $exception) {
            $this->assertSame('NOTIFICATION_LEASE_LOST', $exception->getMessage());
        }
        $this->assertDatabaseHas('notification_runner_lease', ['owner' => $newOwner, 'fence' => 100]);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'processing']);
    }

    public function test_fair_batches_process_another_organisation_despite_older_backlog(): void
    {
        $this->record();
        $this->record();
        $b = Organisation::query()->create(['name' => 'Synthetic fairness B']);
        $this->join($this->actor, $b);
        $context = new ExecutionContext($this->actor->id, $b->id, (string) Str::uuid7());
        DB::transaction(fn () => $this->recorder->record($context, 'hello.records.create', (string) Str::uuid7(), 1, ['title'], 'hello.record.created'));
        $result = $this->runner()->run(2);
        $this->assertSame(2, $result['events']);
        $this->assertSame(1, DB::table('notification_outbox')->where('organisation_id', $this->organisation->id)->where('status', 'queued')->count());
        $this->assertSame(0, DB::table('notification_outbox')->where('organisation_id', $b->id)->where('status', 'queued')->count());
    }

    public function test_persisted_round_robin_cursor_prevents_old_org_backlog_starvation(): void
    {
        $this->record();
        $this->record();
        $b = Organisation::query()->create(['name' => 'Synthetic round robin B']);
        $this->join($this->actor, $b);
        $context = new ExecutionContext($this->actor->id, $b->id, (string) Str::uuid7());
        DB::transaction(fn () => $this->recorder->record($context, 'hello.records.create', (string) Str::uuid7(), 1, ['title'], 'hello.record.created'));
        // The first selected org is determined only by stable ID; the checkpoint survives new runner objects.
        $this->runner()->run(1);
        $this->runner()->run(1);
        $this->assertSame(1, DB::table('notification_outbox')->where('organisation_id', $this->organisation->id)->where('status', 'queued')->count());
        $this->assertSame(0, DB::table('notification_outbox')->where('organisation_id', $b->id)->where('status', 'queued')->count());
    }

    public function test_framework_mail_rendering_uses_private_individual_address_and_no_sensitive_payload(): void
    {
        // An in-memory transport proves the framework rendering path without contacting any provider.
        $transport = new ArrayTransport;
        $mailer = new Mailer('notification-memory-proof', app('view'), $transport, app('events'));
        $mailer->alwaysFrom('no-reply@example.test', 'Kampilo Test');
        $original = Mail::getFacadeRoot();
        Mail::swap($mailer);
        config(['notifications.live_email_enabled' => true, 'notifications.allowed_recipient' => $this->actor->email, 'mail.default' => 'smtp', 'mail.mailers.smtp.timeout' => 5]);
        try {
            (new BoundedMailSender)->send($this->actor, 'Hello Kampilo', 'Er is een Hello-record aangemaakt.');
            $this->assertCount(1, $transport->messages());
            $message = $transport->messages()->first()->getOriginalMessage();
            $this->assertSame([$this->actor->email], array_map(static fn ($address) => $address->getAddress(), $message->getTo()));
            $this->assertSame([], $message->getCc());
            $this->assertStringContainsString('Er is een Hello-record aangemaakt.', $message->getTextBody());
            $this->assertStringContainsString('Open Kampilo', $message->getTextBody());
            $this->assertStringNotContainsString($this->resource, $message->getTextBody());
        } finally {
            Mail::swap($original);
        }
    }

    private function record(): void
    {
        DB::transaction(fn () => $this->recorder->record($this->context, 'hello.records.create', $this->resource, 1, ['title', 'status'], 'hello.record.created'));
    }

    private function runner(?NotificationMailSender $mail = null): NotificationRunner
    {
        return new NotificationRunner($this->registry, $this->notifications, $mail ?? $this->sender());
    }

    private function join(User $user, Organisation $organisation): Membership
    {
        $membership = Membership::query()->create(['organisation_id' => $organisation->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = OrganisationRole::query()->create(['organisation_id' => $organisation->id, 'name' => 'Notification role '.Str::uuid7()]);
        DB::table('membership_roles')->insert(['organisation_id' => $organisation->id, 'membership_id' => $membership->id, 'role_id' => $role->id]);
        foreach (['hello.records.read', 'core.notifications.read', 'core.notifications.update'] as $permission) {
            DB::table('role_permissions')->insert(['organisation_id' => $organisation->id, 'role_id' => $role->id, 'permission' => $permission]);
        }

        return $membership;
    }

    private function sender(bool $fail = false, ?\Closure $afterSend = null): NotificationMailSender
    {
        return new class($fail, $afterSend) implements NotificationMailSender
        {
            public int $sent = 0;

            public string $title = '';

            public string $message = '';

            public function __construct(private bool $fail, private ?\Closure $afterSend) {}

            public function available(User $recipient): bool
            {
                return true;
            }

            public function send(User $recipient, string $title, string $message): void
            {
                $this->sent++;
                $this->title = $title;
                $this->message = $message;
                if ($this->afterSend !== null) {
                    ($this->afterSend)();
                }
                if ($this->fail) {
                    throw new RuntimeException('Synthetic transport uncertainty');
                }
            }
        };
    }
}
