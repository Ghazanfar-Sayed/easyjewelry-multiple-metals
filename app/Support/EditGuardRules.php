<?php

namespace App\Support;

/**
 * The classic edit forms App\Http\Middleware\EnsureFreshEdit checks (App\Support\EditGuard): every
 * ClosingDateRules::FORMS entry with a 'doc' (the dated edit forms — same 'doc', 'id' and 'when'
 * specs) plus EXTRA for the forms that have no date.
 *
 * Rule keys:
 *  - 'doc'      the EditGuard::DOCS document
 *  - 'id'       where the record id comes from (an input, or 'query:<key>')
 *  - 'when'     only checked when this input (the save button) is posted
 *  - 'ids' / 'tokens'  forms saving many records at once: parallel input arrays of ids and tokens
 *  - 'methods'  default POST
 *
 * A new classic edit form gets <x-edit-guard doc="..."> inside its <form> and, if ClosingDateRules
 * does not list it with a 'doc', an EXTRA entry (PORTING_GUIDE.md).
 */
class EditGuardRules
{
    public const EXTRA = [
        'editrole' => ['doc' => 'role', 'id' => 'roleid'],
        // re-saving a revaluation draft (revaluationid 0 = a new one: nothing to check)
        'metalrevaluation' => ['doc' => 'metal_revaluation', 'id' => 'revaluationid', 'when' => 'savemetalrevaluation'],
        'metalrevaluationnonbarcode' => ['doc' => 'metal_revaluation', 'id' => 'revaluationid', 'when' => 'savemetalrevaluation'],
        // master data modals (filled by AjaxController::ajaxedit)
        'modals/modaleditaccount' => ['doc' => 'account', 'id' => 'editaccountid'],
        'modals/modaleditaccountopening' => ['doc' => 'account_opening', 'id' => 'editaccountopeningid'],
        'modals/modaleditbranch' => ['doc' => 'branch', 'id' => 'editbranchid'],
        'modals/modaleditcurrency' => ['doc' => 'currency', 'id' => 'editcurrencyid'],
        'modals/modaleditfield' => ['doc' => 'field', 'id' => 'editfieldid', 'when' => 'saveeditfield'],
        'modals/modaledititem' => ['doc' => 'item', 'id' => 'edititemid'],
        'modals/modaledititemcategory' => ['doc' => 'item_category', 'id' => 'edititemcategoryid', 'when' => 'saveedititemcategory'],
        'modals/modaleditlocation' => ['doc' => 'location', 'id' => 'editlocationid', 'when' => 'saveeditlocation'],
        'modals/modaleditparty' => ['doc' => 'party', 'id' => 'editpartyid'],
        'modals/modaleditpartyopening' => ['doc' => 'party_opening', 'id' => 'editpartyopeningid'],
        'modals/modaleditpartytype' => ['doc' => 'party_type', 'id' => 'editpartytypeid', 'when' => 'saveeditpartytype'],
        'modals/modaleditreminder' => ['doc' => 'reminder', 'id' => 'editreminderid', 'when' => 'saveeditreminder'],
        'modals/modaleditsalesman' => ['doc' => 'salesman', 'id' => 'editsalesmanid', 'when' => 'saveeditsalesman'],
        'modals/modaledituser' => ['doc' => 'user', 'id' => 'edituserid'],
        'modals/modaleditvatcode' => ['doc' => 'vat_code', 'id' => 'editvatcodeid', 'when' => 'saveeditvatcode'],
        'modals/modaleditmetaltype' => ['doc' => 'metal_type', 'id' => 'editmetaltypeid', 'when' => 'saveeditmetaltype'],
        // weights / tags / remarks / locations of the barcodes a document created
        'barcodeitemsshow' => ['doc' => 'barcode', 'ids' => 'itemsubdetailid', 'tokens' => 'itemsubdetailtoken', 'when' => 'savebarcodeitemsshow'],
        'barcodeitemsshow1' => ['doc' => 'barcode', 'ids' => 'itemsubdetailid', 'tokens' => 'itemsubdetailtoken', 'when' => 'savebarcodeitemsshow'],
    ];

    /** ajaxedit type => the edit modals it fills (a party row fills the party and the party opening modal). */
    public const AJAXEDIT_TYPES = [
        1 => ['user'],
        2 => ['currency'],
        5 => ['party', 'party_opening'],
        6 => ['branch'],
        7 => ['item'],
        13 => ['account', 'account_opening'],
        14 => ['location'],
        15 => ['field'],
        38 => ['reminder'],
        39 => ['item_category'],
        40 => ['party_type'],
        41 => ['salesman'],
        43 => ['vat_code'],
        44 => ['metal_type'],
    ];

    /** ajaxdelete / LegacyDeleter types of master data => the edit forms of the record (the documents come from ClosingDateRules::DELETE_TYPES). */
    public const DELETE_MASTER_TYPES = [
        1 => ['user'],
        2 => ['currency'],
        5 => ['party', 'party_opening'],
        6 => ['branch'],
        7 => ['item'],
        13 => ['account', 'account_opening'],
        34 => ['field'],
        38 => ['reminder'],
        39 => ['item_category'],
        40 => ['party_type'],
        41 => ['salesman'],
        43 => ['vat_code'],
        44 => ['metal_type'],
    ];

    /**
     * The edit forms a delete of (type, id) would pull the record from under: refused while somebody
     * else holds one of them (EditGuard::guardLock()).
     *
     * @return list<string>
     */
    public static function deleteDocs(int $type): array
    {
        $doc = ClosingDateRules::DELETE_TYPES[$type] ?? null;
        if ($doc !== null) {
            return EditGuard::has($doc) ? [$doc] : [];
        }

        return self::DELETE_MASTER_TYPES[$type] ?? [];
    }

    public static function rule(string $path): ?array
    {
        $path = trim($path, '/');
        if (isset(self::EXTRA[$path])) {
            return self::EXTRA[$path];
        }
        $rule = ClosingDateRules::FORMS[$path] ?? null;

        return ($rule !== null && isset($rule['doc']) && EditGuard::has($rule['doc'])) ? $rule : null;
    }

    /**
     * The [id, token] pairs one request saves, [] when the rule does not apply to it.
     *
     * @return list<array{0: int, 1: ?string}>
     */
    public static function targets(array $rule, array $input, array $query): array
    {
        if (isset($rule['when']) && ! array_key_exists($rule['when'], $input)) {
            return [];
        }
        if (isset($rule['ids'])) {
            $ids = array_values((array) ($input[$rule['ids']] ?? []));
            $tokens = array_values((array) ($input[$rule['tokens']] ?? []));

            return array_map(fn ($i) => [(int) $ids[$i], $tokens[$i] ?? null], array_keys($ids));
        }

        return [[(int) ClosingDateRules::value($rule['id'], $input, $query), $input[EditGuard::FIELD] ?? null]];
    }
}
