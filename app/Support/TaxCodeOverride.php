<?php

namespace App\Support;

use App\Services\VatReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-line tax code override (FTA plan R1.1; QuickBooks lets the tax code of each line be changed).
 *
 * By default the rules give every line its code (App\Support\TaxCodeResolver, stamped by
 * App\Support\TaxCodeStamper). A user with the PERMISSION may pick another active code for one line of
 * an invoice, sales return, bill or purchase return, with a reason. Then:
 *
 *  - the line's VAT follows the code: the VAT rate for SR, nothing for ZR / EX / OS / IG / RC (an RC line
 *    carries no VAT; the reverse charge is accounted for on the VAT return as before). SR is refused on a
 *    tax-free document (switch the document to Tax). The VAT is worked out on the server
 *    (InvoiceMath / BillMath / ReturnMath, ClassicInvoiceInput / ClassicDocumentInput), never taken from
 *    the browser;
 *  - the line keeps the chosen code and its rate (vat_code / vat_rate) with vat_code_override = 1 and the
 *    reason (vat_code_reason); the stamper and the nightly stamp command leave it alone;
 *  - the document's audit log shows the code of every line, "(override: reason)" on an overridden one,
 *    before and after an edit;
 *  - the VAT registers, the VAT return, the FTA Audit File and the General Ledger read the stamped code.
 *
 * A line without an override is decided by the rules, as before. A user without the permission may still
 * save a document whose lines were overridden by someone else, as long as the overrides stay as they were.
 */
class TaxCodeOverride
{
    /** The role permission (Settings > Roles, "special" permissions). */
    public const PERMISSION = 'tax.override_code';

    /** document kind => VatReturnService::BOX side */
    public const SIDES = ['invoice' => 'sale', 'salesreturn' => 'sale', 'bill' => 'purchase', 'purchasereturn' => 'purchase'];

    /** The posted Classic fields: one per line, in the order of item_id[]. */
    public const CODE_FIELD = 'line_tax_code';

    public const REASON_FIELD = 'line_tax_reason';

    public const REASON_MAX = 255;

    /** The logged-in user may override a line's tax code. */
    public static function allowed(): bool
    {
        return LegacyAccess::can(self::PERMISSION);
    }

    /**
     * The codes a line of this kind of document may be given: the codes of tbl_vat_code (adjustment codes
     * OA / IA excluded) that the VAT return knows for its side. code => "SR — Standard Rated".
     *
     * @return array<string, string>
     */
    public static function codes(string $kind): array
    {
        $side = self::SIDES[$kind] ?? 'sale';
        $known = array_keys(VatReturnService::BOX[$side]);

        $codes = [];
        foreach (DB::table('tbl_vat_code')->where('kind', '<>', 'adjustment')->orderBy('id')->get(['code', 'name']) as $row) {
            $code = strtoupper((string) $row->code);
            if (in_array($code, $known, true)) {
                $codes[$code] = $code.' — '.$row->name;
            }
        }

        return $codes;
    }

    /** A posted code as stored: upper case, trimmed, null for "the rules decide". */
    public static function clean(mixed $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
    }

    /**
     * The VAT percentage of a line: what the rules give ($ruleRate) without an override; with one, the
     * VAT rate for SR on a taxable document and 0 for every other code.
     */
    public static function vatPercent(mixed $code, float $ruleRate, bool $documentTaxable): float
    {
        $code = self::clean($code);
        if ($code === null) {
            return $ruleRate;
        }

        return $documentTaxable && $code === 'SR' ? (float) cfg('vat_rate', 0) : 0.0;
    }

    /**
     * The override columns of a line as it is inserted (none for "the rules decide": the stamper fills
     * the code after the save).
     *
     * @return array<string, mixed>
     */
    public static function columns(mixed $code, mixed $reason): array
    {
        $code = self::clean($code);
        if ($code === null) {
            return ['vat_code_override' => 0, 'vat_code_reason' => null];
        }

        return [
            'vat_code' => $code,
            'vat_rate' => TaxCodeResolver::rateOf($code),
            'vat_code_override' => 1,
            'vat_code_reason' => mb_substr(trim((string) $reason), 0, self::REASON_MAX),
        ];
    }

    /** columns() for line $i of a Classic post. */
    public static function columnsFromRequest(Request $request, int $i): array
    {
        $codes = array_values((array) $request->input(self::CODE_FIELD, []));
        $reasons = array_values((array) $request->input(self::REASON_FIELD, []));

        return self::columns($codes[$i] ?? null, $reasons[$i] ?? null);
    }

    /**
     * The overrides of a Classic post: line index => [item_id, code, reason] (lines without one left out).
     *
     * @return array<int, array{item_id: int, code: string, reason: string}>
     */
    public static function fromRequest(Request $request): array
    {
        $items = array_values((array) $request->input('item_id', []));
        $codes = array_values((array) $request->input(self::CODE_FIELD, []));
        $reasons = array_values((array) $request->input(self::REASON_FIELD, []));

        $out = [];
        foreach ($items as $i => $itemId) {
            if (($code = self::clean($codes[$i] ?? null)) !== null) {
                $out[$i] = ['item_id' => (int) $itemId, 'code' => $code, 'reason' => trim((string) ($reasons[$i] ?? ''))];
            }
        }

        return $out;
    }

    /**
     * The overrides of a panel form's line rows (each with item_id, tax_code, tax_code_reason).
     *
     * @return array<int, array{item_id: int, code: string, reason: string}>
     */
    public static function fromItems(array $items): array
    {
        $out = [];
        foreach (array_values($items) as $i => $row) {
            if (is_array($row) && ($code = self::clean($row['tax_code'] ?? null)) !== null) {
                $out[$i] = ['item_id' => (int) ($row['item_id'] ?? 0), 'code' => $code, 'reason' => trim((string) ($row['tax_code_reason'] ?? ''))];
            }
        }

        return $out;
    }

    /**
     * The overridden lines of a saved document, in line order: line index => [item_id, code, reason, rank]
     * (rank: the place of the line among the lines of the same item, from 0; the edit pages match on it).
     *
     * @return array<int, array{item_id: int, code: string, reason: string, rank: int}>
     */
    public static function existing(string $kind, int $id): array
    {
        if ($id <= 0 || ! isset(TaxCodeStamper::DOCUMENTS[$kind])) {
            return [];
        }
        [, $lines, $key] = TaxCodeStamper::DOCUMENTS[$kind];

        $out = [];
        $seen = [];
        foreach (DB::table($lines)->where($key, $id)->orderBy('id')->get(['item_id', 'vat_code', 'vat_code_override', 'vat_code_reason'])->values() as $i => $line) {
            $rank = $seen[(int) $line->item_id] = ($seen[(int) $line->item_id] ?? -1) + 1;
            if ((int) $line->vat_code_override === 1) {
                $out[$i] = ['item_id' => (int) $line->item_id, 'code' => (string) $line->vat_code, 'reason' => (string) $line->vat_code_reason, 'rank' => $rank];
            }
        }

        return $out;
    }

    /**
     * A Classic edit page without the "Line tax codes" control (editinvoice1 / editinvoice2) re-creates the
     * lines of the document: the overrides its lines carried are put back into the post (CODE_FIELD /
     * REASON_FIELD, by the index of item_id[]) so the VAT follows them (normalize()) and the new lines keep
     * them (columnsFromRequest()). Whatever the browser posted in those fields is ignored: the page has no
     * control for them. Called after the post was checked: the overrides come from the saved lines.
     *
     * A saved override goes to the posted line that is the same line (match()): the same barcode, else the
     * same item in the same place among the lines of that item, else the next line of the same item. An
     * override no line takes any more (its line was removed or changed to another item), and an SR override
     * on a document switched to tax-free, are dropped: the rules decide that line, and the audit log of the
     * save says so (droppedNote()).
     *
     * @return list<array{item_id: int, code: string, reason: string}> the overrides dropped
     */
    public static function keepExisting(Request $request, string $kind, int $id, bool $documentTaxable): array
    {
        self::$dropped = [];

        $items = array_values((array) $request->input('item_id', []));
        $details = array_values((array) $request->input('productdetailsid', []));
        $posted = [];
        foreach ($items as $i => $itemId) {
            $posted[$i] = ['item_id' => (int) $itemId, 'details_id' => (int) ($details[$i] ?? 0)];
        }

        $codes = array_fill(0, count($items), '');
        $reasons = array_fill(0, count($items), '');
        [$matched, $saved] = self::match(self::existingLines($kind, $id), $posted);
        foreach ($matched as $i => $override) {
            $codes[$i] = $override['code'];
            $reasons[$i] = $override['reason'];
        }

        $dropped = array_values(array_map(fn (array $o) => ['item_id' => $o['item_id'], 'code' => $o['code'], 'reason' => $o['reason']], $saved));

        // a tax-free document charges no VAT: an SR line cannot stay SR
        if (! $documentTaxable) {
            foreach ($codes as $i => $code) {
                if ($code === 'SR') {
                    $dropped[] = ['item_id' => (int) $items[$i], 'code' => $code, 'reason' => $reasons[$i]];
                    $codes[$i] = '';
                    $reasons[$i] = '';
                }
            }
        }

        $request->merge([self::CODE_FIELD => $codes, self::REASON_FIELD => $reasons]);
        self::$dropped = $dropped;

        return $dropped;
    }

    /**
     * Pairs the saved overrides with the posted lines. A posted line takes at most one override; the
     * passes go from the surest to the loosest: the same item and barcode (a barcode is on one line
     * only), the same item in the same place among the lines of that item (the 2nd chain line stays the
     * 2nd), then the next free line of the same item.
     *
     * @param  list<array{item_id: int, details_id: int, rank: int, code: string, reason: string}>  $saved
     * @param  array<int, array{item_id: int, details_id: int}>  $posted  line index => line
     * @return array{0: array<int, array>, 1: array<int, array>} [line index => override, the overrides left over]
     */
    public static function match(array $saved, array $posted): array
    {
        $rank = [];
        $seen = [];
        foreach ($posted as $i => $line) {
            $rank[$i] = $seen[$line['item_id']] = ($seen[$line['item_id']] ?? -1) + 1;
        }

        $passes = [
            fn (array $o, array $line, int $i) => $o['details_id'] > 0 && $line['details_id'] === $o['details_id'],
            fn (array $o, array $line, int $i) => $rank[$i] === $o['rank'],
            fn (array $o, array $line, int $i) => true,
        ];

        $matched = [];
        foreach ($passes as $pass) {
            foreach ($saved as $k => $override) {
                foreach ($posted as $i => $line) {
                    if (isset($matched[$i]) || $line['item_id'] !== $override['item_id'] || ! $pass($override, $line, $i)) {
                        continue;
                    }
                    $matched[$i] = $override;
                    unset($saved[$k]);
                    break;
                }
            }
        }
        ksort($matched);

        return [$matched, $saved];
    }

    /**
     * What the audit log of a save adds when keepExisting() dropped overrides ('' when none); read once.
     */
    public static function droppedNote(): string
    {
        $dropped = self::$dropped;
        self::$dropped = [];
        if ($dropped === []) {
            return '';
        }

        $names = DB::table('tbl_item')->whereIn('id', array_column($dropped, 'item_id'))->pluck('item_code', 'id');
        $parts = array_map(fn (array $o) => ($names[$o['item_id']] ?? 'item #'.$o['item_id']).' '.$o['code'].' ('.$o['reason'].')', $dropped);

        return ' — tax code override dropped, the rules decide the line now: '.implode(', ', $parts);
    }

    /** @var list<array{item_id: int, code: string, reason: string}> the overrides the last keepExisting() dropped */
    private static array $dropped = [];

    /**
     * The overridden lines of a saved document, in line order, with their barcode (item_details_id, 0
     * where the line table has none) and their place among the lines of the same item (rank, from 0).
     *
     * @return list<array{item_id: int, details_id: int, rank: int, code: string, reason: string}>
     */
    private static function existingLines(string $kind, int $id): array
    {
        if ($id <= 0 || ! isset(TaxCodeStamper::DOCUMENTS[$kind])) {
            return [];
        }
        [, $lines, $key] = TaxCodeStamper::DOCUMENTS[$kind];
        $hasDetails = Schema::hasColumn($lines, 'item_details_id');

        $out = [];
        $seen = [];
        foreach (DB::table($lines)->where($key, $id)->orderBy('id')->get() as $line) {
            $rank = $seen[(int) $line->item_id] = ($seen[(int) $line->item_id] ?? -1) + 1;
            if ((int) $line->vat_code_override !== 1) {
                continue;
            }
            $out[] = [
                'item_id' => (int) $line->item_id,
                'details_id' => $hasDetails ? (int) $line->item_details_id : 0,
                'rank' => $rank,
                'code' => (string) $line->vat_code,
                'reason' => (string) $line->vat_code_reason,
            ];
        }

        return $out;
    }

    /**
     * Why these overrides cannot be saved, or null.
     *
     * @param  array<int, array{item_id: int, code: string, reason: string}>  $overrides  line index => override
     * @param  int|null  $documentId  the document being edited (its own overrides may be kept by anyone)
     */
    public static function error(string $kind, bool $documentTaxable, array $overrides, ?int $documentId = null): ?string
    {
        if ($overrides === []) {
            return null;
        }

        if (! self::allowed() && self::signature($overrides) !== self::signature(self::existing($kind, (int) $documentId))) {
            return 'You may not change the tax code of a line: your role needs the permission "Tax codes: change the tax code of a line".';
        }

        $codes = self::codes($kind);
        foreach ($overrides as $i => $override) {
            $line = 'Line '.($i + 1).': ';
            if (! isset($codes[$override['code']])) {
                return $line.'"'.$override['code'].'" is not a tax code a line may have ('.implode(', ', array_keys($codes)).').';
            }
            if (mb_strlen(trim($override['reason'])) < 3) {
                return $line.'give the reason for changing the tax code to '.$override['code'].'.';
            }
            if (mb_strlen($override['reason']) > self::REASON_MAX) {
                return $line.'the reason for the tax code is longer than '.self::REASON_MAX.' characters.';
            }
            if ($override['code'] === 'SR' && ! $documentTaxable) {
                return $line.'a tax-free document charges no VAT, so a line cannot be standard rated (SR): switch the document to Tax.';
            }
        }

        return null;
    }

    /** error() for a Classic post of a document kind. */
    public static function requestError(Request $request, string $kind, bool $documentTaxable): ?string
    {
        $id = (int) ($request->query('id') ?? $request->input('id') ?? 0);

        return self::error($kind, $documentTaxable, self::fromRequest($request), $id ?: null);
    }

    /** What the audit log shows as a line's tax code. */
    public static function auditText(object $line): string
    {
        $code = (string) ($line->vat_code ?? '');
        if ((int) ($line->vat_code_override ?? 0) === 1) {
            return trim($code.' (override: '.trim((string) ($line->vat_code_reason ?? '')).')');
        }

        return $code;
    }

    /**
     * FTA plan R1.1: a document with an overridden line has its making incl. VAT (header totalmaking, the
     * VAT of an unfix document) worked out line by line — the making plus the VAT rate on the making of
     * every line that carries VAT — instead of the whole making × (1 + rate). Nothing changes on a
     * document without an override or a tax-free one. Every taxed Unfix document is worked out this way
     * too, override or not (App\Support\MakingVat): a zero-rated line's making carries no VAT.
     *
     * @param  iterable<object|array>  $lines  with totalmaking and vat
     */
    public static function totalMaking(iterable $lines, float $subtotalmaking, bool $documentTaxable): float
    {
        if (! $documentTaxable) {
            return $subtotalmaking;
        }

        $rate = (float) cfg('vat_rate', 0);
        $total = $subtotalmaking;
        foreach ($lines as $line) {
            $line = (object) $line;
            if (abs((float) str_replace(',', '', (string) ($line->vat ?? 0))) >= 0.005) {
                $total += (float) str_replace(',', '', (string) ($line->totalmaking ?? 0)) * $rate / 100;
            }
        }

        return $total;
    }

    /** Whether any line row has an override (tax_code set). */
    public static function anyIn(iterable $rows): bool
    {
        foreach ($rows as $row) {
            if (self::clean(((array) $row)['tax_code'] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, array{item_id: int, code: string, reason: string}>  $overrides */
    private static function signature(array $overrides): array
    {
        $out = array_map(fn (array $o) => $o['item_id'].'|'.$o['code'].'|'.trim($o['reason']), array_values($overrides));
        sort($out);

        return $out;
    }
}
