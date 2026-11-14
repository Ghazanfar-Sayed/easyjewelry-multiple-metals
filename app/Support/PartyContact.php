<?php

namespace App\Support;

/**
 * The contact number (with its dialling code, App\Support\PhoneNumber) and the nationality (a
 * country of App\Support\Countries) of the Add / Edit Party forms of both UIs, checked the same way.
 */
class PartyContact
{
    /**
     * The tbl_party columns contact_number + nationality: [columns, error or null], the error as
     * ['field' => 'contact_number' | 'nationality', 'message' => …].
     *
     * $country is the dialling-code picker (null when the form posted none), $party the edited row
     * (null for a new party): its number without a code and a nationality typed before the list
     * may stay as they are.
     *
     * @return array{0: array{contact_number: string, nationality: string}, 1: ?array{field: string, message: string}}
     */
    public static function fromInput(?string $country, mixed $number, mixed $nationality, ?object $party = null): array
    {
        [$contact, $error] = PhoneNumber::fromInput($country, $number, $party ? (string) $party->contact_number : null);
        if ($error !== null) {
            return [[], ['field' => 'contact_number', 'message' => $error]];
        }

        $nationality = Countries::nationalityFromInput($nationality, $party ? (string) $party->nationality : null);
        if ($nationality === null) {
            return [[], ['field' => 'nationality', 'message' => 'Choose the nationality from the list of countries.']];
        }

        return [['contact_number' => $contact, 'nationality' => $nationality], null];
    }

    /** The Classic modals' inputs (contact_country<suffix>, contact_number<suffix>, nationality<suffix>). */
    public static function classic(array $input, string $suffix, ?object $party = null): array
    {
        return self::fromInput(
            array_key_exists('contact_country'.$suffix, $input) ? (string) $input['contact_country'.$suffix] : null,
            $input['contact_number'.$suffix] ?? '',
            $input['nationality'.$suffix] ?? '',
            $party,
        );
    }
}
