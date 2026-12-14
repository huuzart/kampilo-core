<?php

namespace App\Contacts;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Bind a recorded membership only after its Control or employee account-ownership proof succeeds. */
final class ContactMembershipBinder
{
    /** Legacy invitation compatibility: create the tenant person only after actual account proof. */
    public function afterEmployeeAcceptance(string $activationId): void
    {
        abort_unless(Str::isUuid($activationId), 422);
        DB::transaction(function () use ($activationId): void {
            $proof = DB::table('employee_activations')->where('id', $activationId)->where('status', 'accepted')->lockForUpdate()->first();
            abort_unless($proof !== null && $proof->accepted_at !== null, 409, 'employee_contact_proof_required');
            DB::table('organisations')->where('id', $proof->organisation_id)->lockForUpdate()->firstOrFail();
            $member = DB::table('memberships')->where('organisation_id', $proof->organisation_id)->where('id', $proof->membership_id)->where('user_id', $proof->user_id)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($member !== null, 409, 'employee_contact_membership_required');
            $link = DB::table('contact_account_links')->where('organisation_id', $proof->organisation_id)->where('user_id', $proof->user_id)->lockForUpdate()->first();
            if ($member->contact_id !== null) {
                abort_unless($link !== null && (int) $link->contact_id === (int) $member->contact_id, 409, 'employee_contact_link_conflict');
                app(CatalogProfiles::class)->requireUsablePerson($proof->organisation_id, (int) $member->contact_id);
                if ($link->status === 'active') {
                    return;
                }
                abort_unless($link->status === 'pending' && $link->source === 'recorded_membership', 409, 'employee_contact_link_conflict');
                DB::table('contact_account_links')->where('organisation_id', $proof->organisation_id)->where('contact_id', $member->contact_id)->where('user_id', $proof->user_id)->update(['status' => 'active', 'source' => 'accepted_employee_invitation', 'accepted_at' => $proof->accepted_at, 'updated_at' => now()]);

                return;
            }
            abort_unless($link === null, 409, 'employee_contact_link_conflict');
            $contactId = DB::table('contacts')->insertGetId(['organisation_id' => $proof->organisation_id, 'public_id' => (string) Str::uuid7(), 'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email, 'locale' => $member->locale, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            app(CatalogProfiles::class)->initializePerson($proof->organisation_id, $contactId);
            DB::table('contact_account_links')->insert(['organisation_id' => $proof->organisation_id, 'contact_id' => $contactId, 'user_id' => $proof->user_id, 'status' => 'active', 'source' => 'accepted_employee_invitation', 'accepted_at' => $proof->accepted_at, 'created_at' => now(), 'updated_at' => now()]);
            $changed = DB::table('memberships')->where('organisation_id', $proof->organisation_id)->where('id', $member->id)->where('user_id', $proof->user_id)->whereNull('contact_id')->update(['contact_id' => $contactId]);
            abort_unless($changed === 1, 409, 'employee_contact_link_conflict');
        });
    }

    public function afterControlAcceptance(string $onboardingId): void
    {
        abort_unless(Str::isUuid($onboardingId), 422);
        DB::transaction(function () use ($onboardingId): void {
            $proof = DB::table('control_onboardings')->where('id', $onboardingId)->where('status', 'accepted')->lockForUpdate()->first();
            abort_unless($proof !== null && $proof->accepted_at !== null, 409, 'control_contact_proof_required');
            abort_unless(DB::table('control_organisation_profiles')->where('organisation_id', $proof->organisation_id)->exists(), 409, 'control_contact_proof_required');
            DB::table('organisations')->where('id', $proof->organisation_id)->lockForUpdate()->firstOrFail();
            $member = DB::table('memberships')->where('organisation_id', $proof->organisation_id)->where('user_id', $proof->user_id)->where('status', 'active')->lockForUpdate()->first();
            abort_unless($member !== null, 409, 'control_contact_membership_required');
            $link = DB::table('contact_account_links')->where('organisation_id', $proof->organisation_id)->where('user_id', $proof->user_id)->lockForUpdate()->first();
            if ($member->contact_id !== null) {
                $contact = DB::table('contacts')->where('organisation_id', $proof->organisation_id)->where('id', $member->contact_id)->lockForUpdate()->first();
                abort_unless($contact !== null && $link !== null && (int) $link->contact_id === (int) $contact->id, 409, 'control_contact_link_conflict');
                app(CatalogProfiles::class)->requireUsablePerson($proof->organisation_id, (int) $contact->id);
                if ($link->status === 'active') {
                    return;
                }
                abort_unless($link->status === 'pending' && $link->source === 'recorded_membership', 409, 'control_contact_link_conflict');
                DB::table('contact_account_links')->where('organisation_id', $proof->organisation_id)->where('contact_id', $contact->id)->where('user_id', $proof->user_id)->update([
                    'status' => 'active', 'source' => 'accepted_control_onboarding', 'accepted_at' => $proof->accepted_at, 'updated_at' => now(),
                ]);

                return;
            }
            abort_unless($link === null, 409, 'control_contact_link_conflict');
            $seed = DB::table('contacts')->where('organisation_id', $proof->organisation_id)->where('public_id', $proof->id)->lockForUpdate()->first();
            if ($seed !== null) {
                abort_if(DB::table('contact_account_links')->where('organisation_id', $proof->organisation_id)->where('contact_id', $seed->id)->exists(), 409, 'control_contact_link_conflict');
                $contactId = (int) $seed->id;
                app(CatalogProfiles::class)->requireUsablePerson($proof->organisation_id, $contactId);
            } else {
                // The company profile is not the person's profile; private User phone/address are never read.
                $contactId = DB::table('contacts')->insertGetId([
                    'organisation_id' => $proof->organisation_id, 'public_id' => (string) Str::uuid7(),
                    'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email,
                    'locale' => $member->locale, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                app(CatalogProfiles::class)->initializePerson($proof->organisation_id, $contactId);
            }
            DB::table('contact_account_links')->insert([
                'organisation_id' => $proof->organisation_id, 'contact_id' => $contactId, 'user_id' => $proof->user_id,
                'status' => 'active', 'source' => 'accepted_control_onboarding', 'accepted_at' => $proof->accepted_at,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $changed = DB::table('memberships')->where('organisation_id', $proof->organisation_id)->where('id', $member->id)->where('user_id', $proof->user_id)->whereNull('contact_id')->update(['contact_id' => $contactId]);
            abort_unless($changed === 1, 409, 'control_contact_link_conflict');
        });
    }
}
