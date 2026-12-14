<?php

namespace App\Identity;

use App\Licensing\VerifiedLicenses;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Throwable;

final class WelcomeDelivery
{
    /** Dedicated encrypted identity delivery; no generic business outbox tokens.
     * @return array{processed:int,transport:string}
     */
    public function run(int $limit = 10): array
    {
        $fake = app()->environment(['local', 'testing']) && (Notification::getFacadeRoot() instanceof NotificationFake || config('mail.default') === 'array');
        $smtp = ! $fake && app(WelcomeSmtp::class)->configured();
        abort_unless(($fake || $smtp) && $limit >= 1 && $limit <= 10, 403, 'welcome_transport_not_configured');
        DB::table('identity_welcome_deliveries')->where('status', 'processing')->where('lease_until', '<=', now())->update(['status' => 'uncertain', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
        $count = 0;
        $deadline = microtime(true) + 30;
        foreach (DB::table('identity_welcome_deliveries')->where('status', 'queued')->whereExists(function ($licenses): void {
            $licenses->selectRaw('1')->from('verified_control_licenses')->whereColumn('verified_control_licenses.organisation_id', 'identity_welcome_deliveries.organisation_id');
        })->orderBy('activation_id')->limit($limit)->get() as $row) {
            if (microtime(true) >= $deadline) {
                break;
            }
            // Provision and entitlement are separate durable commands. Missing first entitlement is waiting, not a failed delivery.
            if (! DB::table('verified_control_licenses')->where('organisation_id', $row->organisation_id)->exists()) {
                continue;
            }
            $owner = (string) Str::uuid();
            if (DB::table('identity_welcome_deliveries')->where('activation_id', $row->activation_id)->where('status', 'queued')->update(['status' => 'processing', 'lease_owner' => $owner, 'lease_until' => now()->addSeconds(15), 'attempted_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }
            $state = 'suppressed';
            try {
                $activation = DB::table('control_onboardings')->where('id', $row->activation_id)->where('status', 'pending')->where('expires_at', '>', now())->first();
                $org = $activation === null ? null : DB::table('organisations')->where('id', $activation->organisation_id)->where('status', 'active')->first();
                $licenceStillAllowed = $activation !== null && app(VerifiedLicenses::class)->organisationAllowed((string) $activation->organisation_id);
                if ($licenceStillAllowed && $org !== null && is_string($row->encrypted_url)) {
                    $url = Crypt::decryptString($row->encrypted_url);
                    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                    $user = User::query()->whereKey($activation->user_id)->first();
                    if ($user !== null && hash_equals((string) $activation->email, $user->email) && is_string($query['token'] ?? null) && app(ActivationBroker::class)->broker()->tokenExists($user, $query['token'])) {
                        Notification::route('mail', (string) $activation->email)->notifyNow(new WelcomeMail($url, (string) $org->name, (string) $activation->email));
                        $state = $fake ? 'fakeaccepted' : 'provideraccepted';
                    }
                }
            } catch (Throwable) {
                $state = $fake ? 'failed' : 'uncertain';
            }
            DB::table('identity_welcome_deliveries')->where('activation_id', $row->activation_id)->where('status', 'processing')->where('lease_owner', $owner)->where('lease_until', '>', now())->update(['status' => $state, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
            $count++;
        }

        return ['processed' => $count, 'transport' => $fake ? 'local_fake_only' : 'control_managed_welcome'];
    }
}
