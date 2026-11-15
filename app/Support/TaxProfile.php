<?php

namespace App\Support;

/**
 * The company's tax details (FTA plan F2): what the FTA Audit File's company table and the VAT
 * return need — legal name in English and Arabic, address, emirate, TRN, and the tax agency / tax
 * agent who files for the company. Saved by Settings > General in both UIs, which share these rules.
 */
class TaxProfile
{
    /** tbl_config column => [label, max length] for the text fields (FAF data types, Appendix 5) */
    public const FIELDS = [
        'company_name' => ['Company Name', 100],
        'company_name_ar' => ['Company Name (Arabic)', 100],
        'company_address' => ['Company Address', 500],
        'tax_agency_name' => ['Tax Agency Name', 100],
        'tan' => ['TAN (Tax Agency Number)', 20],
        'tax_agent_name' => ['Tax Agent Name', 100],
        'taan' => ['TAAN (Tax Agent Approval Number)', 20],
    ];

    /** A TRN is 15 digits; blank means "not registered yet". */
    public const TRN_PATTERN = '/^\d{15}$/';

    public static function trnError(mixed $trn): ?string
    {
        $trn = trim((string) $trn);

        return $trn === '' || preg_match(self::TRN_PATTERN, $trn) ? null : 'The TRN must be exactly 15 digits.';
    }

    /**
     * The posted tax details as tbl_config columns, or the first error as [field, message].
     *
     * @param  array<string, mixed>  $input  keyed by column name
     * @return array{0: array<string, string>|null, 1: array{field: string, message: string}|null}
     */
    public static function fromInput(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $column => [$label, $max]) {
            $value = trim((string) ($input[$column] ?? ''));
            if (mb_strlen($value) > $max) {
                return [null, ['field' => $column, 'message' => $label.' may be at most '.$max.' characters.']];
            }
            $values[$column] = $value;
        }

        if ($values['company_name'] === '') {
            return [null, ['field' => 'company_name', 'message' => 'Company Name is required.']];
        }

        $values['trn'] = trim((string) ($input['trn'] ?? ''));
        if (($error = self::trnError($values['trn'])) !== null) {
            return [null, ['field' => 'trn', 'message' => $error]];
        }

        $emirate = trim((string) ($input['emirate'] ?? ''));
        if ($emirate !== '' && ! Emirates::valid($emirate)) {
            return [null, ['field' => 'emirate', 'message' => 'Choose an emirate from the list.']];
        }
        $values['emirate'] = $emirate;

        return [$values, null];
    }
}
