<?php

namespace App\Support;

/**
 * The import details of a purchase bill (FTA plan F5): the customs declaration (cargo clearance /
 * import permit) number, the import VAT paid at UAE customs and the country the goods came from.
 *
 * The FTA Audit File's purchase listing carries the permit number (PermitNo, String[20]); the VAT
 * return reports the import VAT paid through customs in its own box (Box 6) and a supplier abroad is
 * reverse charge (App\Support\TaxCodeResolver). Saved by every bill form of both UIs with these rules.
 */
class BillImport
{
    /** tbl_bill column => default */
    public const COLUMNS = [
        'customs_declaration_no' => '',
        'import_vat_paid' => 0,
        'country_of_origin' => '',
    ];

    /** The classic bill pages' field names (partials/bill-import-fields) => column */
    public const CLASSIC_FIELDS = [
        'customsdeclarationno' => 'customs_declaration_no',
        'importvatpaid' => 'import_vat_paid',
        'countryoforigin' => 'country_of_origin',
    ];

    /**
     * The posted import details as tbl_bill columns, or the first error.
     *
     * @param  array<string, mixed>  $input  keyed by column name
     * @return array{0: array<string, mixed>|null, 1: array{field: string, message: string}|null}
     */
    public static function fromInput(array $input): array
    {
        $number = trim((string) ($input['customs_declaration_no'] ?? ''));
        if (mb_strlen($number) > 20) {
            return [null, ['field' => 'customs_declaration_no', 'message' => 'The customs declaration number may be at most 20 characters.']];
        }

        $rawVat = str_replace(',', '', trim((string) ($input['import_vat_paid'] ?? '')));
        if ($rawVat !== '' && (! is_numeric($rawVat) || (float) $rawVat < 0)) {
            return [null, ['field' => 'import_vat_paid', 'message' => 'The import VAT must be a number of 0 or more.']];
        }
        $vat = round((float) $rawVat, 2);
        if ($vat > 0 && $number === '') {
            return [null, ['field' => 'customs_declaration_no', 'message' => 'Import VAT paid at customs needs the customs declaration number.']];
        }

        $country = strtoupper(trim((string) ($input['country_of_origin'] ?? '')));
        if ($country !== '' && ! Countries::valid($country)) {
            return [null, ['field' => 'country_of_origin', 'message' => 'Choose a country from the list.']];
        }

        return [['customs_declaration_no' => $number, 'import_vat_paid' => $vat, 'country_of_origin' => $country], null];
    }

    /** fromInput() for a classic bill page's request. */
    public static function fromClassic(array $post): array
    {
        $input = [];
        foreach (self::CLASSIC_FIELDS as $field => $column) {
            $input[$column] = $post[$field] ?? self::COLUMNS[$column];
        }

        return self::fromInput($input);
    }
}
