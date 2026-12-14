<?php

namespace App\Contacts;

use App\Identity\VerificationSmtp;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Only explicit Contact invitation outbox rows; no recipient discovery or automatic uncertain retry. */
final class ContactInvitationDelivery
{
    public function __construct(private ContactInvitations $invitations) {}

    /** @return array{processed:int,transport:string} */
    public function run(int $limit = 10): array
    {
        abort_unless($limit >= 1 && $limit <= 10, 422);
        $fake = app()->environment(['local', 'testing']) && config('mail.default') === 'array' && config('mail.driver') === null;
        $result = ['processed' => 0, 'transport' => $fake ? 'local_fake_only' : 'managed_contact_invitation'];
        $deadline = microtime(true) + 10;
        // A provider may have accepted a message before a worker vanished. Never resend these rows.
        $expired = DB::table('contact_invitation_deliveries')->where('status', 'processing')->where('lease_until', '<=', now())->orderBy('lease_until')->limit($limit)->get(['invitation_id', 'organisation_id']);
        foreach ($expired as $row) {
            DB::table('contact_invitation_deliveries')->where('organisation_id', $row->organisation_id)->where('invitation_id', $row->invitation_id)->where('status', 'processing')->where('lease_until', '<=', now())
                ->update(['status' => 'uncertain', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
        }
        if (! DB::table('contact_invitation_deliveries')->where('status', 'queued')->exists()
            || (! $fake && (Notification::getFacadeRoot() instanceof NotificationFake || ! app(VerificationSmtp::class)->configured()))) {
            return $result;
        }
        $activity = DB::table('contact_invitation_deliveries')->select('organisation_id')->selectRaw('MAX(attempted_at) as last_attempt')->groupBy('organisation_id');
        $queued = DB::table('contact_invitation_deliveries as d')->leftJoinSub($activity, 'activity', fn ($join) => $join->on('activity.organisation_id', '=', 'd.organisation_id'))
            ->where('d.status', 'queued')->whereIn('d.invitation_id', DB::table('contact_invitation_deliveries')->where('status', 'queued')->selectRaw('MIN(invitation_id)')->groupBy('organisation_id'))
            ->orderBy('activity.last_attempt')->orderBy('d.created_at')->orderBy('d.invitation_id')->limit($limit)->get(['d.*']);
        foreach ($queued as $row) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $owner = (string) Str::uuid7();
            $owned = DB::table('contact_invitation_deliveries')->where('organisation_id', $row->organisation_id)->where('invitation_id', $row->invitation_id);
            if ((clone $owned)->where('status', 'queued')->update(['status' => 'processing', 'lease_owner' => $owner, 'lease_until' => now()->addSeconds(15), 'attempted_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }
            $state = 'suppressed';
            try {
                $fresh = (clone $owned)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())->first();
                if ($fresh !== null && is_string($fresh->encrypted_url)) {
                    $dto = $this->invitations->delivery($row->invitation_id, $row->organisation_id, Crypt::decryptString($fresh->encrypted_url));
                    abort_unless(strlen($dto['recipient']) <= 254 && filter_var($dto['recipient'], FILTER_VALIDATE_EMAIL) !== false, 404);
                    if ((clone $owned)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())->exists()) {
                        Notification::route('mail', $dto['recipient'])->notifyNow(new ContactInvitationMail($dto['url'], $dto['organisationName'], $dto['recipient']));
                        $state = $fake ? 'fakeaccepted' : 'provideraccepted';
                    }
                }
            } catch (HttpException|DecryptException) {
                $state = 'suppressed';
            } catch (Throwable) {
                $state = 'uncertain';
            }
            DB::transaction(function () use ($owned, $owner, $row, $state): void {
                DB::table('organisations')->where('id', $row->organisation_id)->lockForUpdate()->first();
                if ((clone $owned)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())->lockForUpdate()->first() === null) {
                    return;
                }
                if ($state === 'suppressed') {
                    DB::table('contact_invitations')->where('organisation_id', $row->organisation_id)->where('id', $row->invitation_id)->where('status', 'pending')
                        ->update(['status' => 'superseded', 'updated_at' => now()]);
                }
                (clone $owned)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())
                    ->update(['status' => $state, 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            }, 3);
            $result['processed']++;
        }

        return $result;
    }
}
