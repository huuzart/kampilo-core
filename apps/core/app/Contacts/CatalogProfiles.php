<?php

namespace App\Contacts;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Writers call these within their existing organisation-locked transaction. */
final class CatalogProfiles
{
    public function profile(string $organisationId, int $contactId): stdClass
    {
        $profile = DB::table('contact_profiles')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->first();
        abort_unless($profile !== null && in_array($profile->kind, ['person', 'company', 'branch'], true), 409, 'contact_catalog_metadata_required');

        return $profile;
    }

    public function requireUsablePerson(string $organisationId, int $contactId): stdClass
    {
        $profile = $this->profile($organisationId, $contactId);
        abort_unless($profile->kind === 'person' && $profile->archived_at === null, 409, 'contact_person_unavailable');

        return $profile;
    }

    public function initializePerson(string $organisationId, int $contactId): void
    {
        $this->initialize($organisationId, $contactId, 'person', null);
    }

    public function initialize(string $organisationId, int $contactId, string $kind, ?string $name): void
    {
        abort_unless(in_array($kind, ['person', 'company', 'branch'], true), 422);
        abort_unless(DB::table('contacts')->where('organisation_id', $organisationId)->where('id', $contactId)->exists(), 404);
        $existing = DB::table('contact_profiles')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->first();
        if ($existing !== null) {
            abort_unless($existing->kind === $kind && $existing->name === $name, 409, 'contact_kind_conflict');

            return;
        }
        DB::table('contact_profiles')->insert(['organisation_id' => $organisationId, 'contact_id' => $contactId, 'kind' => $kind, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $this->writePrimaryFromLegacy($organisationId, $contactId);
    }

    /** @return array{companyNumber:?string,vatNumber:?string} */
    public function companyNumbers(string $organisationId, int $contactId): array
    {
        $numbers = DB::table('contact_company_numbers')
            ->where('organisation_id', $organisationId)->where('contact_id', $contactId)
            ->first(['company_number', 'vat_number']);

        return ['companyNumber' => $numbers?->company_number, 'vatNumber' => $numbers?->vat_number];
    }

    /** @param array<string,mixed> $input */
    public function writeCompanyNumbers(string $organisationId, int $contactId, array $input): void
    {
        // A missing PATCH field preserves the stored value. An explicit null clears it.
        $values = [];
        foreach (['companyNumber' => 'company_number', 'vatNumber' => 'vat_number'] as $field => $column) {
            if (array_key_exists($field, $input)) {
                $values[$column] = $input[$field];
            }
        }
        if ($values === []) {
            return;
        }
        abort_unless($this->profile($organisationId, $contactId)->kind === 'company', 422);
        DB::table('contact_company_numbers')->updateOrInsert(
            ['organisation_id' => $organisationId, 'contact_id' => $contactId],
            $values,
        );
    }

    /** Compatibility writer: caller already updates contact version and invitation evidence. */
    public function writePrimaryFromLegacy(string $organisationId, int $contactId): void
    {
        $profile = $this->profile($organisationId, $contactId);
        $contact = DB::table('contacts')->where('organisation_id', $organisationId)->where('id', $contactId)->first();
        abort_unless($contact !== null, 404);
        $values = ['street' => $contact->address_street, 'number' => $contact->address_number, 'postal_code' => $contact->address_postal_code, 'city' => $contact->address_city, 'country' => $contact->address_country];
        if ($profile->primary_address_id === null) {
            if (count(array_filter($values, fn ($value) => is_string($value) && trim($value) !== '')) === 0) {
                return;
            }
            $id = DB::table('contact_addresses')->insertGetId(['organisation_id' => $organisationId, 'public_id' => (string) Str::uuid7(), 'contact_id' => $contactId, 'label' => 'Hoofdadres', 'purpose' => 'general', ...$values, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('contact_profiles')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->update(['primary_address_id' => $id, 'updated_at' => now()]);

            return;
        }
        $address = DB::table('contact_addresses')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->where('id', $profile->primary_address_id)->first();
        abort_unless($address !== null, 409, 'contact_primary_address_invalid');
        foreach ($values as $key => $value) {
            if ($value !== $address->$key) {
                DB::table('contact_addresses')->where('id', $address->id)->update([...$values, 'version' => (int) $address->version + 1, 'updated_at' => now()]);

                return;
            }
        }
    }

    /** Mirror a canonical primary address; a changed primary is a profile/evidence mutation. */
    public function writeLegacyFromPrimary(string $organisationId, int $contactId): int
    {
        $profile = $this->profile($organisationId, $contactId);
        $contact = DB::table('contacts')->where('organisation_id', $organisationId)->where('id', $contactId)->first();
        $address = DB::table('contact_addresses')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->where('id', $profile->primary_address_id)->first();
        abort_unless($contact !== null && $address !== null, 409, 'contact_primary_address_invalid');
        $values = ['address_street' => $address->street, 'address_number' => $address->number, 'address_postal_code' => $address->postal_code, 'address_city' => $address->city, 'address_country' => $address->country];
        $version = (int) $contact->version + 1;
        DB::table('contacts')->where('id', $contactId)->where('organisation_id', $organisationId)->update([...$values, 'version' => $version, 'updated_at' => now()]);
        $this->invalidateInvitations($organisationId, $contactId);

        return $version;
    }

    public function invalidateInvitations(string $organisationId, int $contactId): void
    {
        $ids = DB::table('contact_invitations')->where('organisation_id', $organisationId)->where('contact_id', $contactId)->where('status', 'pending')->pluck('id')->all();
        DB::table('contact_invitations')->where('organisation_id', $organisationId)->whereIn('id', $ids)->update(['status' => 'superseded', 'updated_at' => now()]);
        DB::table('contact_invitation_deliveries')->where('organisation_id', $organisationId)->whereIn('invitation_id', $ids)->update(['status' => 'suppressed', 'encrypted_url' => null, 'lease_owner' => null, 'lease_until' => null, 'updated_at' => now()]);
    }
}
