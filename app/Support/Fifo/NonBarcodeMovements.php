<?php

namespace App\Support\Fifo;

use App\Support\OpeningPricing;
use App\Support\PurityDifference;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every stock movement of the non-barcoded items (tbl_item.barcodeable = 2) as FIFO Movements —
 * the in/out sources of the non-barcode stock ledger (App\Filament\Pages\Items\NonBarcodeStock)
 * except the branch transfers, which do not change the company-wide cost of an item.
 *
 * Values (cost basis = the line excl. VAT, metal + making, in the base currency):
 *  - a purchase and its return move the stock at the item's standard purity; what the difference with the
 *    actual purity cost is left out of the stock's value (App\Support\PurityDifference);
 *  - retail documents (type 2) are settled in money, so the line subtotal is the full amount;
 *  - wholesale documents (type 1) leave the metal owed in weight: their subtotal holds the metal
 *    at the document's own rate + the making — when that rate is 0 the metal is unpriced, so a
 *    bill line enters at the average cost on hand + its making and an invoice line's revenue is
 *    its making + the FIFO cost of the metal (no metal profit is invented);
 *  - a Fix metal opening is priced: its metal value + making, in the base currency at its rate;
 *  - Unfix openings, exchanges in and metal received on a voucher carry no price: they enter at the
 *    average cost on hand (a voucher's metalozrate is not used — it is the gold rate even on
 *    the silver vouchers);
 *  - exchanges out, metal paid and purchase returns are settlements: they leave stock at FIFO cost.
 */
final class NonBarcodeMovements
{
    /** @return list<Movement> */
    public static function all(): array
    {
        $movements = [];

        // ---- purchases ----
        foreach (self::lines('tbl_bill_details', 'tbl_bill', 'bill_id', 'billtype') as $r) {
            $amount = (float) $r->subtotal * self::rate($r->exchangerate);
            $unpriced = (int) $r->doctype === 1 && (float) $r->metalozrate <= 0;
            if (! $unpriced) {
                // the difference of purity is a cost of its own, not of the stock (App\Support\PurityDifference)
                $amount -= PurityDifference::valueAtLinePrice($r) * self::rate($r->exchangerate);
            }

            $movements[] = self::movement($r, Movement::PURCHASE, value: $unpriced ? null : $amount, making: $unpriced ? $amount : 0.0);
        }

        // ---- openings: Unfix unpriced, Fix (App\Support\OpeningPricing) at its metal value + making ----
        foreach (self::lines('tbl_opening_details', 'tbl_opening', 'opening_id', 'openingtype') as $r) {
            $fix = (int) $r->doctype === OpeningPricing::FIX;
            $movements[] = self::movement($r, Movement::OPENING,
                value: $fix ? ((float) $r->metalvalue + (float) $r->totalmaking) * self::rate($r->exchangerate) : null);
        }

        // ---- metal exchanges: type 2 in, type 1 out ----
        foreach (self::lines('tbl_exchange_metal_details', 'tbl_exchange_metal', 'exchange_metal_id') as $r) {
            if ((int) $r->type === 2) {
                $movements[] = self::movement($r, Movement::EXCHANGE_IN);
            } elseif ((int) $r->type === 1) {
                $movements[] = self::movement($r, Movement::EXCHANGE_OUT);
            }
        }

        // ---- metal vouchers (company stock only: to_party = 0): type 2 received, type 1 paid ----
        $vouchers = DB::table('tbl_transaction_metal as d')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('i.barcodeable', 2)
            ->where('d.to_party', 0)
            ->whereIn('d.type', [1, 2])
            ->select('d.id as line_id', 'd.transaction_metal_id as doc_id', 'd.item_id', 'd.branch', 'd.quantity', 'd.gweight', 'd.pweight', 'd.date', 'd.type')
            ->get();

        foreach ($vouchers as $r) {
            if ((int) $r->type === 2) {
                $movements[] = self::movement($r, Movement::RECEIPT);
            } else {
                $movements[] = self::movement($r, Movement::PAYMENT);
            }
        }

        // ---- sales returns ----
        foreach (self::lines('tbl_sales_return_details', 'tbl_sales_return', 'salesreturn_id', 'salesreturntype') as $r) {
            $movements[] = self::movement($r, Movement::SALES_RETURN,
                revenue: (float) $r->subtotal * self::rate($r->exchangerate),
                revenueIncludesCost: (int) $r->doctype === 1 && (float) $r->metalozrate <= 0);
        }

        // ---- sales ----
        foreach (self::lines('tbl_invoice_details', 'tbl_invoice', 'invoice_id', 'invoicetype') as $r) {
            $movements[] = self::movement($r, Movement::SALE,
                revenue: (float) $r->subtotal * self::rate($r->exchangerate),
                revenueIncludesCost: (int) $r->doctype === 1 && (float) $r->metalozrate <= 0);
        }

        // ---- purchase returns ----
        foreach (self::lines('tbl_purchase_return_details', 'tbl_purchase_return', 'purchasereturn_id') as $r) {
            $movements[] = self::movement($r, Movement::PURCHASE_RETURN);
        }

        return $movements;
    }

    /** Detail lines of non-barcoded items joined to their document (date, type, rates). */
    private static function lines(string $details, string $document, string $foreign, ?string $typeColumn = null): Collection
    {
        $hasMoney = ! in_array($document, ['tbl_opening', 'tbl_exchange_metal'], true);

        return DB::table($details.' as d')
            ->join($document.' as h', 'h.id', '=', 'd.'.$foreign)
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('i.barcodeable', 2)
            ->select('d.id as line_id', 'd.'.$foreign.' as doc_id', 'd.item_id', 'd.branch', 'd.quantity', 'd.gweight', 'd.pweight', 'h.date')
            ->when($document === 'tbl_exchange_metal', fn (Builder $q) => $q->addSelect('d.type'))
            ->when($hasMoney, fn (Builder $q) => $q->addSelect('d.subtotal', 'd.stone_weight', 'h.metalozrate', 'h.exchangerate'))
            ->when($document === 'tbl_opening', fn (Builder $q) => $q->addSelect('d.metalvalue', 'd.totalmaking', 'h.exchangerate'))
            ->when(PurityDifference::on($details), fn (Builder $q) => $q->addSelect('d.purity_diff', 'd.totalmaking', 'd.stone_value'))
            ->when($typeColumn !== null, fn (Builder $q) => $q->addSelect('h.'.$typeColumn.' as doctype'))
            ->get();
    }

    private static function movement(object $r, string $kind, ?float $value = null, float $making = 0.0, float $revenue = 0.0, bool $revenueIncludesCost = false): Movement
    {
        return new Movement(
            itemId: (int) $r->item_id,
            date: (string) $r->date,
            kind: $kind,
            pweight: PurityDifference::stockWeight($r), // a purchase line's at the standard purity
            gweight: (float) $r->gweight,
            quantity: (float) $r->quantity,
            branch: (int) $r->branch,
            value: $value,
            making: $making,
            revenue: $revenue,
            revenueIncludesCost: $revenueIncludesCost,
            documentId: (int) $r->doc_id,
            lineId: (int) $r->line_id,
            stoneWeight: (float) ($r->stone_weight ?? 0),
        );
    }

    /** Base-currency factor of a document amount (amount * exchangerate; 0 / empty = 1). */
    private static function rate(mixed $exchangerate): float
    {
        $rate = (float) $exchangerate;

        return $rate > 0 ? $rate : 1.0;
    }
}
