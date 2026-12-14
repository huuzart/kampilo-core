<?php

namespace App\Contacts;

use stdClass;

final class ContactData
{
    public static function complete(stdClass $contact): bool
    {
        foreach (['first_name', 'last_name', 'email', 'phone', 'address_street', 'address_number', 'address_postal_code', 'address_city', 'address_country'] as $field) {
            if (! is_string($contact->$field) || trim($contact->$field) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string,mixed>
     */
    public static function project(stdClass $contact): array
    {
        return ['id' => $contact->public_id, 'firstName' => $contact->first_name ?? '', 'lastName' => $contact->last_name ?? '', 'email' => $contact->email, 'phone' => $contact->phone,
            'address' => ['street' => $contact->address_street, 'number' => $contact->address_number, 'postalCode' => $contact->address_postal_code, 'city' => $contact->address_city, 'country' => $contact->address_country],
            'locale' => $contact->locale, 'profileComplete' => self::complete($contact), 'version' => (int) $contact->version];
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public static function values(array $input): array
    {
        return ['first_name' => $input['firstName'], 'last_name' => $input['lastName'], 'email' => mb_strtolower(trim($input['email'])), 'phone' => $input['phone'],
            'address_street' => $input['addressStreet'], 'address_number' => $input['addressNumber'], 'address_postal_code' => $input['addressPostalCode'], 'address_city' => $input['addressCity'], 'address_country' => $input['addressCountry'], 'locale' => $input['locale']];
    }
}
