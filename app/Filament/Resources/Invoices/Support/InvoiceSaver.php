<?php

namespace App\Filament\Resources\Invoices\Support;

use App\Filament\Support\InvoiceMath;
use App\Models\Invoice;
use App\Support\DocumentFixing;
use App\Support\DocumentMetal;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\InvoiceMetalRate;
use App\Support\InvoiceNumber;
use App\Support\Legacy;
use App\Support\MakingVat;
use App\Support\NoGoldValue;
use App\Support\Stones;
use App\Support\StoneStock;
use App\Support\TaxCodeOverride;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The database writes of the legacy invoice pages, copied from the ported
 * CreateinvoiceController::store(), CreateinvoicewholesaleController::store() and
 * EditinvoiceController::store():
 *
 *  - tbl_invoice row with the manual id from tbl_invoice_number.branch_N (+ increment);
 *  - tbl_invoice_details rows; barcode lines mark tbl_item_barcode out_type = 2 /
 *    out_ref_id / out_ref_details_id and available = 1, non-barcode lines reduce
 *    tbl_item_nonbarcode (rem_qty / rem_gweight / rem_pweight, inserting a negative row
 *    when the item has no stock row in the branch);
 *  - a tbl_fix_metal row for hedged invoices (amount = total − total making, the metal value only: the
 *    header total making carries the stones, App\Support\MakingVat);
 *  - stones (App\Support\Stones): stone_weight / stone_rate / stone_value per line, their totals on the header,
 *    a non-barcode line's stone grams out of (an edit: back into) the stock (App\Support\StoneStock);
 *  - tbl_transaction_currency receipts (type 2) for each payment row (retail only);
 *  - tbl_invoice_audit via recordInvoiceAudit().
 *
 * $data uses the form field names (legacy $_POST names where they existed): items[] with
 * item_id, item_details_id, barcodeable, description, purity, quantity, gweight, pweight,
 * unitmaking, totalmaking, subtotal, vat, total; payments[] with method, bank_account,
 * amount; roundingamount → roundoff; salesman; branch; metal_type_id (App\Support\DocumentMetal: the
 * invoice's one metal, create only — an edit keeps the stored one); metal_rate (App\Support\InvoiceMetalRate:
 * a non-gold invoice's price of one pure gram, NULL on Gold / Mixed).
 */
class InvoiceSaver
{
    /** tbl_invoice_number has one counter column per branch (branch_1 … branch_4). */
    public static function branchColumn(int|string|null $branch): ?string
    {
        $branch = (int) $branch;

        return ($branch >= 1 && $branch <= 4) ? 'branch_'.$branch : null;
    }

    /** The next invoice id of a branch (what the legacy page showed in "Invoice #"), skipping numbers in use. */
    public static function nextNumber(int|string|null $branch): ?int
    {
        return InvoiceNumber::next($branch);
    }

    /**
     * Create an invoice (retail or wholesale). Returns the new invoice id.
     *
     * @throws DuplicateInvoiceNumberException when the number was used meanwhile
     */
    public static function create(array $data, string $mode): int
    {
        $branch = (int) ($data['branch'] ?? 0);
        $invoiceId = self::nextNumber($branch);
        if ($invoiceId === null) {
            throw new RuntimeException('No invoice number counter exists for branch '.$branch.'.');
        }

        $wholesale = $mode === InvoiceMath::WHOLESALE;
        $userId = Legacy::userId();
        $date = todbdate($data['date'] ?? null, date('Y-m-d'));
        $items = self::lines($data);
        // App\Support\DocumentMetal: an invoice is for one metal — the page's (?metal=), else the branch's only metal, else its lines'
        $data['metal_type_id'] = DocumentMetal::assertForNew($branch, $data['metal_type_id'] ?? null, self::itemIds($items), 'data.items', 'invoice');
        self::guardTaxCodes($items, $data, null);
        self::guardMetalRate($data);
        self::guardHedge($data);
        $payments = $wholesale ? [] : self::payments($data);
        $currency = self::currency($data);

        [$subtotalmaking, $totalmaking] = self::making($items, $data);

        try {
            DB::transaction(function () use ($data, $wholesale, $branch, &$invoiceId, $userId, $date, $items, $payments, $currency, $subtotalmaking, $totalmaking) {
                // FTA plan F10: the number is taken with the counter row locked (the one shown while
                // still free, else the next free one) and the counter moves past it
                $invoiceId = InvoiceNumber::take($branch, $invoiceId) ?? $invoiceId;

                DB::table('tbl_invoice')->insert([
                    'id' => $invoiceId,
                    'invoicetype' => (int) ($data['invoicetype'] ?? 0),
                    'invoicehedgetype' => (int) ($data['invoicehedgetype'] ?? 0),
                    'invoicetax' => (int) ($data['invoicetax'] ?? 0),
                    'invoicerefnumber' => (string) ($data['invoicerefnumber'] ?? ''),
                    'memo' => (string) ($data['memo'] ?? ''),
                    'memo' => (string) ($data['memo'] ?? ''),
                    'invoiceterm' => (int) ($data['invoiceterm'] ?? 1),
                    // wholesale "Don't use gold value" (Unfix W/O Hedge only)
                    NoGoldValue::FIELD => $wholesale ? NoGoldValue::forSave($data[NoGoldValue::FIELD] ?? false, $data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null) : 0,
                    'metalozrate' => InvoiceMath::num($data['metalozrate'] ?? 0),
                    'metalgrate' => InvoiceMath::num($data['metalgrate'] ?? 0),
                    'metalexchangerate' => InvoiceMath::num($data['metalexchangerate'] ?? 0),
                    'metal_type_id' => $data['metal_type_id'],
                    InvoiceMetalRate::INPUT => self::metalRate($data),
                    'date' => $date,
                    // FTA plan F6: the date of supply, kept only when it differs from the invoice date
                    'supply_date' => self::supplyDate($data, $date),
                    // E-invoicing W0: the payment due date (blank = date + payment terms)
                    'due_date' => EInvoiceSettings::dueDate($data['due_date'] ?? null, $date),
                    'party' => (int) ($data['party'] ?? 0),
                    'currency' => $currency,
                    'exchangerate' => InvoiceMath::num($data['exchangerate'] ?? 1),
                    'totalquantity' => InvoiceMath::num($data['totalquantity'] ?? 0),
                    'totalgweight' => InvoiceMath::num($data['totalgweight'] ?? 0),
                    'totalpweight' => InvoiceMath::num($data['totalpweight'] ?? 0),
                    ...self::stoneTotals($items),
                    'subtotalmaking' => $subtotalmaking,
                    'totalmaking' => $totalmaking,
                    'subtotal' => InvoiceMath::num($data['subtotal'] ?? 0),
                    'vat' => InvoiceMath::num($data['vat'] ?? 0),
                    'roundoff' => InvoiceMath::num($data['roundingamount'] ?? 0),
                    'total' => InvoiceMath::num($data['total'] ?? 0),
                    'credit' => $wholesale ? 0 : InvoiceMath::num($data['credit'] ?? 0),
                    'salesman' => (int) ($data['salesman'] ?? 0),
                    'creator' => $userId,
                    'branch' => $branch,
                ]);

                self::insertLines($invoiceId, $items, $branch);
                self::insertFixMetal($invoiceId, $data, $items, $date, $currency, $branch, $userId);
                self::insertPayments($invoiceId, $payments, $data, $date, $currency, $branch, $userId);

                recordInvoiceAudit($invoiceId, 'Added', $userId);
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new DuplicateInvoiceNumberException($invoiceId, $e);
            }
            throw $e;
        }

        return $invoiceId;
    }

    /**
     * Edit an invoice: put the old lines back in stock, drop the old details / fixings /
     * payments, update the header and re-insert everything (legacy editinvoice.php order).
     */
    public static function update(Invoice $record, array $data): void
    {
        $id = (int) $record->id;
        $branch = (int) $record->branch;
        $userId = Legacy::userId();
        $date = todbdate($data['date'] ?? null, date('Y-m-d'));
        $items = self::lines($data);
        // App\Support\DocumentMetal: the lines stay of the invoice's metal, which an edit never changes (a Mixed invoice, NULL, keeps today's rules)
        $data['metal_type_id'] = DB::table('tbl_invoice')->where('id', $id)->value('metal_type_id');
        DocumentMetal::assertForEdit($data['metal_type_id'], self::itemIds($items), 'data.items', 'invoice');
        self::guardTaxCodes($items, $data, $id);
        self::guardMetalRate($data);
        self::guardHedge($data);
        $payments = self::payments($data);
        $currency = (int) ($data['currency'] ?? 0) ?: (int) $record->currency;

        [$subtotalmaking, $totalmaking] = self::making($items, $data);

        DB::transaction(function () use ($data, $id, $record, $branch, $userId, $date, $items, $payments, $currency, $subtotalmaking, $totalmaking) {
            $before = captureInvoiceState($id);

            // Put the previously sold items back in stock.
            foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $old) {
                $item = DB::table('tbl_item')->where('id', $old->item_id)->first();

                if ((int) ($item->barcodeable ?? 0) === 1) {
                    DB::table('tbl_item_barcode')->where('id', $old->item_details_id)->update([
                        'out_type' => 0,
                        'out_ref_id' => 0,
                        'out_ref_details_id' => 0,
                        'available' => 0,
                    ]);
                } elseif ((int) ($item->barcodeable ?? 0) === 2) {
                    // back at the rate it left at: the line's making is what the customer was charged, not what the stock cost, so the rate is left alone (nonbarcode_blend_rate())
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [(float) $old->quantity, (float) $old->gweight, (float) $old->pweight, $old->item_id, $old->branch]
                    );
                    // its stones back in stock too (App\Support\StoneStock)
                    StoneStock::back((int) $old->item_id, (int) $old->branch, (float) $old->stone_weight, (float) $old->stone_rate);
                }
            }

            DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();
            DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();
            DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();

            DB::table('tbl_invoice')->where('id', $id)->update([
                'invoicetype' => (int) ($data['invoicetype'] ?? 0),
                'invoicehedgetype' => (int) ($data['invoicehedgetype'] ?? 0),
                // saved without its gold value: kept while the invoice stays Unfix W/O Hedge (App\Support\NoGoldValue)
                NoGoldValue::FIELD => NoGoldValue::forSave(NoGoldValue::stored($record), $data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null),
                'invoicetax' => (int) ($data['invoicetax'] ?? 0),
                'invoicerefnumber' => (string) ($data['invoicerefnumber'] ?? ''),
                'metalozrate' => InvoiceMath::num($data['metalozrate'] ?? 0),
                'metalgrate' => InvoiceMath::num($data['metalgrate'] ?? 0),
                'metalexchangerate' => InvoiceMath::num($data['metalexchangerate'] ?? 0),
                InvoiceMetalRate::INPUT => self::metalRate($data),
                'date' => $date,
                // FTA plan F6: the date of supply, kept only when it differs from the invoice date
                'supply_date' => self::supplyDate($data, $date),
                // E-invoicing W0: the payment due date (blank = date + payment terms)
                'due_date' => EInvoiceSettings::dueDate($data['due_date'] ?? null, $date),
                'party' => (int) ($data['party'] ?? 0),
                'currency' => $currency,
                'exchangerate' => InvoiceMath::num($data['exchangerate'] ?? 1),
                'totalquantity' => InvoiceMath::num($data['totalquantity'] ?? 0),
                'totalgweight' => InvoiceMath::num($data['totalgweight'] ?? 0),
                'totalpweight' => InvoiceMath::num($data['totalpweight'] ?? 0),
                ...self::stoneTotals($items),
                'subtotalmaking' => $subtotalmaking,
                'totalmaking' => $totalmaking,
                'subtotal' => InvoiceMath::num($data['subtotal'] ?? 0),
                'vat' => InvoiceMath::num($data['vat'] ?? 0),
                'roundoff' => InvoiceMath::num($data['roundingamount'] ?? 0),
                'total' => InvoiceMath::num($data['total'] ?? 0),
                'credit' => InvoiceMath::num($data['credit'] ?? 0),
                'salesman' => (int) ($data['salesman'] ?? 0),
            ]);

            self::insertLines($id, $items, $branch);
            self::insertFixMetal($id, $data, $items, $date, $currency, $branch, $userId);
            self::insertPayments($id, $payments, $data, $date, $currency, $branch, $userId);

            recordInvoiceAudit($id, 'Edited', $userId, $before);
        });
    }

    // ---------------------------------------------------------------- pieces

    /** Normalised line rows (list) from the form state. */
    public static function lines(array $data): array
    {
        $lines = [];
        foreach (($data['items'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $barcodeable = (int) ($row['barcodeable'] ?? 0);
            $itemId = (int) ($row['item_id'] ?? 0);
            $detailsId = (int) ($row['item_details_id'] ?? 0);
            if ($barcodeable === 2 && $detailsId === 0) {
                $detailsId = $itemId; // legacy "00<item id>" cast to int
            }

            $lines[] = [
                // the line's stones, their value worked out again (App\Support\Stones)
                ...Stones::line($row, $data['exchangerate'] ?? 1),
                'item_id' => $itemId,
                'item_details_id' => $detailsId,
                'barcodeable' => $barcodeable,
                'description' => (string) ($row['description'] ?? ''),
                'purity' => InvoiceMath::num($row['purity'] ?? 0),
                'quantity' => InvoiceMath::num($row['quantity'] ?? 0),
                'gweight' => InvoiceMath::num($row['gweight'] ?? 0),
                'pweight' => InvoiceMath::num($row['pweight'] ?? 0),
                'unitmaking' => InvoiceMath::num($row['unitmaking'] ?? 0),
                'totalmaking' => InvoiceMath::num($row['totalmaking'] ?? 0),
                'subtotal' => InvoiceMath::num($row['subtotal'] ?? 0),
                'vat' => InvoiceMath::num($row['vat'] ?? 0),
                'total' => InvoiceMath::num($row['total'] ?? 0),
                // FTA plan R1.1: the tax code a user chose for the line (null: the rules decide)
                'tax_code' => TaxCodeOverride::clean($row['tax_code'] ?? null),
                'tax_code_reason' => trim((string) ($row['tax_code_reason'] ?? '')),
            ];
        }

        return $lines;
    }

    /** Normalised payment rows (list) from the form state. */
    public static function payments(array $data): array
    {
        $rows = [];
        foreach (($data['payments'] ?? []) as $row) {
            if (! is_array($row) || blank($row['method'] ?? null)) {
                continue;
            }
            $rows[] = [
                'method' => (int) $row['method'],
                'bank_account' => (int) ($row['bank_account'] ?? 0),
                'amount' => InvoiceMath::num($row['amount'] ?? 0),
            ];
        }

        return $rows;
    }

    /** Legacy: an empty currency falls back to the party's currency. */
    /** FTA plan F6: the date of supply (Y-m-d), or null when it is blank or the invoice date itself. */
    protected static function supplyDate(array $data, string $date): ?string
    {
        $supply = filled($data['supply_date'] ?? null) ? todbdate($data['supply_date'], null) : null;

        return $supply && $supply !== $date ? $supply : null;
    }

    protected static function currency(array $data): int
    {
        $currency = (int) ($data['currency'] ?? 0);
        if ($currency === 0 && ! empty($data['party'])) {
            $currency = (int) (DB::table('tbl_party')->where('id', (int) $data['party'])->value('currency') ?? 0);
        }

        return $currency;
    }

    /** [subtotalmaking, totalmaking] — Σ line making, plus VAT when the invoice is taxed. */
    /**
     * FTA plan R1.1: the tax codes chosen for lines (TaxCodeOverride::error()) — refused with the reason
     * on the line repeater.
     */
    protected static function guardTaxCodes(array $items, array $data, ?int $id): void
    {
        $error = TaxCodeOverride::error('invoice', (int) ($data['invoicetax'] ?? 1) === 1, TaxCodeOverride::fromItems($items), $id);
        if ($error !== null) {
            throw ValidationException::withMessages(['data.items' => $error]);
        }
    }

    /**
     * Hedge fixes the price of Unfix gold only, at the invoice's rate (App\Support\HedgeFixing) — a non-gold
     * invoice's own metal rate (App\Support\InvoiceMetalRate::hedgeRate()).
     */
    protected static function guardHedge(array $data): void
    {
        $metal = $data['metal_type_id'] ?? null;
        $rate = InvoiceMetalRate::hedgeRate($metal, $data[InvoiceMetalRate::INPUT] ?? null, $data['metalozrate'] ?? 0);
        if (($hedge = HedgeFixing::problem($data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null, $rate, 'invoice')) !== null) {
            $rateField = InvoiceMetalRate::applies($metal) && InvoiceMetalRate::given($data[InvoiceMetalRate::INPUT] ?? null) ? 'data.'.InvoiceMetalRate::INPUT : 'data.metalozrate';
            throw ValidationException::withMessages([($hedge['field'] === 'rate' ? $rateField : 'data.invoicehedgetype') => $hedge['message']]);
        }
    }

    /** A non-gold Fix or hedged invoice needs its metal rate above 0 (App\Support\InvoiceMetalRate::error()). */
    protected static function guardMetalRate(array $data): void
    {
        $error = InvoiceMetalRate::error($data['metal_type_id'] ?? null, $data[InvoiceMetalRate::INPUT] ?? null, $data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null);
        if ($error !== null) {
            throw ValidationException::withMessages(['data.'.InvoiceMetalRate::INPUT => $error]);
        }
    }

    /** tbl_invoice.metal_rate: a non-gold invoice's metal rate, NULL on a Gold / Mixed one (InvoiceMetalRate::forSave()). */
    protected static function metalRate(array $data): ?float
    {
        return InvoiceMetalRate::forSave($data['metal_type_id'] ?? null, $data[InvoiceMetalRate::INPUT] ?? null);
    }

    /**
     * The items of the lines (lines()): each line's item, and a barcode line's barcode's item (its metal decides,
     * App\Support\DocumentMetal::lineItemIds()).
     *
     * @return list<int>
     */
    public static function itemIds(array $items): array
    {
        $barcodes = array_column(array_filter($items, fn (array $row) => (int) ($row['barcodeable'] ?? 0) === 1), 'item_details_id');

        return DocumentMetal::lineItemIds(array_column($items, 'item_id'), $barcodes);
    }

    protected static function making(array $items, array $data): array
    {
        $subtotalmaking = array_sum(array_column($items, 'totalmaking'));

        // FTA plan R1.1: with an overridden line the VAT on the making is worked out line by line
        $totalmaking = TaxCodeOverride::anyIn($items)
            ? TaxCodeOverride::totalMaking($items, $subtotalmaking, (int) ($data['invoicetax'] ?? 1) === 1)
            : InvoiceMath::invoiceTotalMaking($subtotalmaking, $data['invoicetax'] ?? 1);

        // an Unfix invoice's VAT on the making follows each line's tax code: none on a zero-rated line (App\Support\MakingVat);
        // a hedged one is taxed the same way, on the making only (App\Support\HedgeFixing)
        return [$subtotalmaking, MakingVat::total($data['invoicetype'] ?? null, $data['invoicetax'] ?? 1, $items, (float) $subtotalmaking, (float) $totalmaking, $data['invoicehedgetype'] ?? null)];
    }

    /**
     * tbl_invoice.totalstoneweight / totalstonevalue: Σ of the lines' stones (App\Support\Stones).
     *
     * @param  list<array<string, mixed>>  $items  lines()
     * @return array{totalstoneweight: float, totalstonevalue: float}
     */
    protected static function stoneTotals(array $items): array
    {
        return Stones::totals($items);
    }

    protected static function insertLines(int $invoiceId, array $items, int $branch): void
    {
        foreach ($items as $row) {
            $detailsId = DB::table('tbl_invoice_details')->insertGetId([
                'invoice_id' => $invoiceId,
                'item_id' => $row['item_id'],
                'item_details_id' => $row['item_details_id'],
                'description' => $row['description'],
                'purity' => $row['purity'],
                'quantity' => $row['quantity'],
                'gweight' => $row['gweight'],
                'pweight' => $row['pweight'],
                'stone_weight' => $row['stone_weight'],
                'stone_rate' => $row['stone_rate'],
                'stone_value' => $row['stone_value'],
                'unitmaking' => $row['unitmaking'],
                'totalmaking' => $row['totalmaking'],
                'subtotal' => $row['subtotal'],
                'vat' => $row['vat'],
                'total' => $row['total'],
                'branch' => $branch,
            ] + TaxCodeOverride::columns($row['tax_code'] ?? null, $row['tax_code_reason'] ?? null));

            if ($row['barcodeable'] === 1) {
                DB::table('tbl_item_barcode')->where('id', $row['item_details_id'])->update([
                    'out_type' => 2,
                    'out_ref_id' => $invoiceId,
                    'out_ref_details_id' => $detailsId,
                ]);

                DB::table('tbl_item_barcode')->where('id', $row['item_details_id'])->update(['available' => 1]);
            } elseif ($row['barcodeable'] === 2) {
                $count = DB::table('tbl_item_nonbarcode')
                    ->where('item_id', $row['item_id'])
                    ->where('branch', $branch)
                    ->count();

                if ($count == 1) {
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                        [$row['quantity'], $row['gweight'], $row['pweight'], $row['item_id'], $branch]
                    );
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $row['item_id'],
                        'rem_qty' => -1 * $row['quantity'],
                        'rem_gweight' => -1 * $row['gweight'],
                        'rem_pweight' => -1 * $row['pweight'],
                        'unitmaking' => fetchnonbarcodemakingrate($row['item_id'], $branch),
                        'branch' => $branch,
                    ]);
                }

                // its stones leave the stock at their average cost (App\Support\StoneStock); a barcode keeps its own
                StoneStock::out($row['item_id'], $branch, $row['stone_weight']);
            }
        }
    }

    protected static function insertFixMetal(int $invoiceId, array $data, array $items, string $date, int $currency, int $branch, int $userId): void
    {
        // Hedge turns the invoice to the other side at its rate (App\Support\HedgeFixing::type()): an Unfix
        // invoice Sells (the customer owes its price), a Fix one Buys as the legacy page did (owes the grams)
        if (! HedgeFixing::raises($data['invoicetype'] ?? null, $data['invoicehedgetype'] ?? null)) {
            return;
        }

        // the invoice's rounding is absorbed by the fixing: the customer keeps the making + VAT exactly
        $amount = HedgeFixing::amount($data['total'] ?? 0, self::making($items, $data)[1]);
        $memo = 'Invoice #'.$invoiceId;

        DocumentFixing::raise('invoice', [
            'fixingrefnumber' => $memo,
            'metalozrate' => InvoiceMath::num($data['metalozrate'] ?? 0),
            'metalgrate' => InvoiceMath::num($data['metalgrate'] ?? 0),
            'metalexchangerate' => InvoiceMath::num($data['metalexchangerate'] ?? 0),
            'date' => $date,
            'party' => (int) ($data['party'] ?? 0),
            'currency' => $currency,
            'exchangerate' => InvoiceMath::num($data['exchangerate'] ?? 1),
            'memo' => $memo,
            'pweight' => InvoiceMath::num($data['totalpweight'] ?? 0),
            'amount' => $amount,
            'branch' => $branch,
            'creator' => $userId,
            'invoice_id' => $invoiceId,
        ], $items, $data['invoicetype'] ?? null,
            // a non-gold invoice's fixing at the invoice's own metal rate (App\Support\InvoiceMetalRate)
            InvoiceMetalRate::fixingRates($data['metal_type_id'] ?? null, self::metalRate($data)));
    }

    protected static function insertPayments(int $invoiceId, array $payments, array $data, string $date, int $currency, int $branch, int $userId): void
    {
        foreach ($payments as $payment) {
            $memo = 'Paid Invoice #'.$invoiceId;

            DB::table('tbl_transaction_currency')->insert([
                'type' => 2,
                'method' => $payment['method'],
                'date' => $date,
                'party' => (int) ($data['party'] ?? 0),
                'currency' => $currency,
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => $payment['bank_account'],
                'amount' => $payment['amount'],
                'invoiceidpaid' => $invoiceId,
                'creator' => $userId,
                'branch' => $branch,
            ]);
        }
    }
}
